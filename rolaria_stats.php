<?php
require_once __DIR__ . '/config.php';
require_once 'config.php';
checkAuth();

// Configuração de timezone
date_default_timezone_set('Europe/Lisbon');

// Configuração de ambiente
define('APP_ENV', getenv('APP_ENV') ?: 'prod');
define('CACHE_TTL', 300); // 5 minutos
define('MAX_PERIOD_DAYS', 730); // 2 anos
define('SLOW_QUERY_THRESHOLD', 2); // 2 segundos

// Função para logging
function logError($message, $context = []) {
    $log_entry = date('Y-m-d H:i:s') . " - " . $message;
    if (!empty($context)) {
        $log_entry .= " - " . json_encode($context);
    }
    error_log($log_entry . PHP_EOL, 3, __DIR__ . '/logs/statistics_errors.log');
}

// Função para validar datas
function validarDatas($data_inicio, $data_fim) {
    if ($data_inicio && $data_fim) {
        $inicio = strtotime($data_inicio);
        $fim = strtotime($data_fim);
        
        if ($inicio === false || $fim === false) {
            throw new Exception('Formato de data inválido');
        }
        
        if ($inicio > $fim) {
            throw new Exception('Data início não pode ser maior que data fim');
        }
        
        // Limitar período máximo
        $diferenca = ($fim - $inicio) / (60 * 60 * 24);
        if ($diferenca > MAX_PERIOD_DAYS) {
            throw new Exception('Período máximo é de ' . MAX_PERIOD_DAYS . ' dias');
        }
    }
    return true;
}

// Função para cache
function getFromCache($key) {
    if (function_exists('apcu_fetch')) {
        return apcu_fetch($key);
    }
    return false;
}

function setToCache($key, $data, $ttl = CACHE_TTL) {
    if (function_exists('apcu_store')) {
        apcu_store($key, $data, $ttl);
    }
}

// Função para monitorar performance
function measurePerformance($query, $callback) {
    $start_time = microtime(true);
    $result = $callback();
    $execution_time = microtime(true) - $start_time;
    
    if ($execution_time > SLOW_QUERY_THRESHOLD) {
        logError("Query lenta detectada", [
            'query' => $query,
            'time' => $execution_time,
            'file' => __FILE__
        ]);
    }
    
    return $result;
}

// Função para sanitizar ORDER BY
function sanitizeOrderBy($field, $allowed_fields = ['Data', 'Fornecedores', 'Produto', 'total_peso_kg']) {
    if (!in_array($field, $allowed_fields)) {
        return 'Data'; // Valor padrão seguro
    }
    return $field;
}

// Função para rate limiting
function checkRateLimit($ip, $action, $limit = 20, $window = 60) {
    if (!function_exists('apcu_fetch')) {
        return true;
    }
    
    $key = "rate_limit_{$ip}_{$action}";
    $requests = apcu_fetch($key);
    
    if ($requests === false) {
        apcu_store($key, 1, $window);
        return true;
    }
    
    if ($requests >= $limit) {
        return false;
    }
    
    apcu_inc($key);
    return true;
}

// Função para buscar estatísticas gerais com cache
function getEstatisticasGerais($link, $data_inicio = null, $data_fim = null) {
    $cache_key = 'estatisticas_gerais_' . md5($data_inicio . $data_fim);
    
    if ($cached = getFromCache($cache_key)) {
        return $cached;
    }
    
    $where = "WHERE Estado = 1 AND Tipo_Certificacao > 1";
    $params = [];
    $types = "";
    
    if ($data_inicio && $data_fim) {
        $where .= " AND Data BETWEEN ? AND ?";
        $params[] = $data_inicio;
        $params[] = $data_fim;
        $types .= "ss";
    }
    
    $sql = "SELECT 
                COUNT(*) as total_cargas,
                SUM(Tonelada) as total_peso_kg,
                AVG(Tonelada) as peso_medio_kg,
                COUNT(DISTINCT Fornecedores) as total_fornecedores,
                COUNT(DISTINCT Produto) as total_produtos,
                
                SUM(CASE WHEN Tipo_Certificacao = 2 THEN 1 ELSE 0 END) as total_cargas_fsc,
                SUM(CASE WHEN Tipo_Certificacao = 2 THEN Tonelada ELSE 0 END) as total_peso_fsc_kg,
                SUM(CASE WHEN Tipo_Certificacao = 3 THEN 1 ELSE 0 END) as total_cargas_pefc,
                SUM(CASE WHEN Tipo_Certificacao = 3 THEN Tonelada ELSE 0 END) as total_peso_pefc_kg,
                
                SUM(Tonelada * Perc_Alegacao / 100) as peso_certificado_kg,
                SUM(Tonelada * (100 - Perc_Alegacao) / 100) as peso_controlado_kg,
                SUM(Tonelada * Perc_Alegacao) / SUM(Tonelada) as media_alegacao_ponderada,
                
                SUM(CASE WHEN Perc_Alegacao = 100 THEN 1 ELSE 0 END) as total_cargas_100_cert,
                SUM(CASE WHEN Perc_Alegacao = 100 THEN Tonelada ELSE 0 END) as peso_cargas_100_cert_kg,
                SUM(CASE WHEN Perc_Alegacao BETWEEN 1 AND 99 THEN 1 ELSE 0 END) as total_cargas_parcial,
                SUM(CASE WHEN Perc_Alegacao BETWEEN 1 AND 99 THEN Tonelada ELSE 0 END) as peso_cargas_parcial_kg,
                
                SUM(CASE WHEN Fatura IS NOT NULL AND Fatura != '' THEN Tonelada ELSE 0 END) as peso_faturado_kg,
                SUM(CASE WHEN Fatura IS NULL OR Fatura = '' THEN Tonelada ELSE 0 END) as peso_nao_faturado_kg,
                COUNT(CASE WHEN Fatura IS NOT NULL AND Fatura != '' THEN 1 END) as total_faturadas,
                COUNT(CASE WHEN Fatura IS NULL OR Fatura = '' THEN 1 END) as total_nao_faturadas,
                
                MIN(Data) as primeira_data,
                MAX(Data) as ultima_data,
                DATEDIFF(MAX(Data), MIN(Data)) as dias_periodo
                
            FROM tblrolaria 
            $where";
    
    $result = measurePerformance($sql, function() use ($link, $sql, $params, $types) {
        if (count($params) > 0) {
            $stmt = $link->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            return $stmt->get_result();
        } else {
            return $link->query($sql);
        }
    });
    
    $data = $result->fetch_assoc();
    setToCache($cache_key, $data);
    
    return $data;
}

// Função para evolução por produtos
function getEvolucaoPorProdutos($link, $data_inicio = null, $data_fim = null, $tipo = 'diario', $limit = 10) {
    $where = "WHERE Estado = 1 AND Tipo_Certificacao > 1";
    $params = [];
    $types = "";
    
    if ($data_inicio && $data_fim) {
        $where .= " AND Data BETWEEN ? AND ?";
        $params[] = $data_inicio;
        $params[] = $data_fim;
        $types = "ss";
    }
    
    // Subquery para encontrar os top produtos
    $sql_top_produtos = "
        SELECT Produto, SUM(Tonelada) as total_peso
        FROM tblrolaria 
        $where
        GROUP BY Produto
        ORDER BY total_peso DESC
        LIMIT ?";
    
    // Primeira query: buscar top produtos
    $stmt_top = $link->prepare($sql_top_produtos);
    if (!$stmt_top) {
        error_log("Erro na preparação da query top produtos: " . $link->error);
        return ['periodos' => [], 'produtos' => [], 'dados' => []];
    }
    
    // Montar parâmetros para a primeira query
    $top_params = $params;
    $top_types = $types;
    $top_params[] = $limit;
    $top_types .= "i";
    
    if (count($top_params) > 0) {
        $stmt_top->bind_param($top_types, ...$top_params);
    }
    $stmt_top->execute();
    $top_produtos_result = $stmt_top->get_result();
    
    $top_produtos = [];
    while ($row = $top_produtos_result->fetch_assoc()) {
        $top_produtos[] = $row['Produto'];
    }
    
    if (empty($top_produtos)) {
        return ['periodos' => [], 'produtos' => [], 'dados' => []];
    }
    
    // Montar a query principal
    $placeholders = implode(',', array_fill(0, count($top_produtos), '?'));
    
    if ($tipo == 'diario') {
        $groupBy = "DATE(Data)";
        $periodoField = "DATE(Data) as periodo, DATE(Data) as periodo_key";
        $orderBy = "periodo ASC";
    } elseif ($tipo == 'semanal') {
        $groupBy = "YEARWEEK(Data, 1)";
        $periodoField = "CONCAT(YEAR(Data), '-S', WEEK(Data, 1)) as periodo, DATE(MIN(Data)) as inicio_periodo";
        $orderBy = "MIN(Data) ASC";
    } else {
        $groupBy = "DATE_FORMAT(Data, '%Y-%m')";
        $periodoField = "DATE_FORMAT(Data, '%Y-%m') as periodo, DATE_FORMAT(Data, '%b/%Y') as label_periodo";
        $orderBy = "MIN(Data) ASC";
    }
    
    $sql = "
        SELECT 
            $periodoField,
            Produto,
            SUM(Tonelada) as total_peso_kg,
            SUM(Tonelada * Perc_Alegacao / 100) as peso_certificado_kg,
            SUM(Tonelada * (100 - Perc_Alegacao) / 100) as peso_controlado_kg,
            COUNT(*) as total_cargas,
            AVG(Perc_Alegacao) as media_alegacao
        FROM tblrolaria 
        $where
        AND Produto IN ($placeholders)
        GROUP BY $groupBy, Produto
        ORDER BY $orderBy, Produto
    ";
    
    // Preparar parâmetros para a query principal
    $main_params = $params;
    $main_types = $types;
    
    // Adicionar os produtos à lista de parâmetros
    foreach ($top_produtos as $produto) {
        $main_params[] = $produto;
        $main_types .= "s";
    }
    
    $stmt = $link->prepare($sql);
    if (!$stmt) {
        error_log("Erro na preparação da query principal: " . $link->error);
        error_log("SQL: " . $sql);
        return ['periodos' => [], 'produtos' => [], 'dados' => []];
    }
    
    // Bind dos parâmetros
    if (count($main_params) > 0) {
        $stmt->bind_param($main_types, ...$main_params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    // Organizar dados por período
    $dados_por_periodo = [];
    $periodos = [];
    
    while ($row = $result->fetch_assoc()) {
        $periodo_key = $row['periodo'];
        
        if ($tipo == 'mensal') {
            $periodo_label = $row['label_periodo'] ?? $row['periodo'];
        } elseif ($tipo == 'semanal') {
            $periodo_label = $row['periodo'];
        } else {
            $periodo_label = date('d/m/Y', strtotime($row['periodo']));
        }
        
        if (!in_array($periodo_key, $periodos)) {
            $periodos[] = $periodo_key;
        }
        
        if (!isset($dados_por_periodo[$periodo_key])) {
            $dados_por_periodo[$periodo_key] = [
                'label' => $periodo_label,
                'produtos' => [],
                'totais' => ['total' => 0, 'certificado' => 0, 'controlado' => 0]
            ];
        }
        
        $dados_por_periodo[$periodo_key]['produtos'][$row['Produto']] = [
            'total' => floatval($row['total_peso_kg']) / 1000,
            'certificado' => floatval($row['peso_certificado_kg']) / 1000,
            'controlado' => floatval($row['peso_controlado_kg']) / 1000,
            'cargas' => intval($row['total_cargas']),
            'media_alegacao' => floatval($row['media_alegacao'])
        ];
        
        $dados_por_periodo[$periodo_key]['totais']['total'] += floatval($row['total_peso_kg']) / 1000;
        $dados_por_periodo[$periodo_key]['totais']['certificado'] += floatval($row['peso_certificado_kg']) / 1000;
        $dados_por_periodo[$periodo_key]['totais']['controlado'] += floatval($row['peso_controlado_kg']) / 1000;
    }
    
    // Ordenar periodos cronologicamente
    sort($periodos);
    
    // Reorganizar dados por periodo ordenado
    $dados_ordenados = [];
    foreach ($periodos as $periodo_key) {
        $dados_ordenados[$periodo_key] = $dados_por_periodo[$periodo_key];
    }
    
    return [
        'periodos' => $periodos,
        'produtos' => $top_produtos,
        'dados' => $dados_ordenados,
        'tipo' => $tipo
    ];
}

// Função para estatísticas por fornecedor
function getEstatisticasPorFornecedor($link, $data_inicio = null, $data_fim = null, $limit = 20) {
    $where = "WHERE Estado = 1 AND Tipo_Certificacao > 1";
    $params = [];
    $types = "";
    
    if ($data_inicio && $data_fim) {
        $where .= " AND Data BETWEEN ? AND ?";
        $params[] = $data_inicio;
        $params[] = $data_fim;
        $types .= "ss";
    }
    
    $sql = "SELECT 
                Fornecedores,
                COUNT(*) as total_cargas,
                SUM(Tonelada) as total_peso_kg,
                AVG(Tonelada) as peso_medio_kg,
                SUM(CASE WHEN Tipo_Certificacao = 2 THEN Tonelada ELSE 0 END) as peso_fsc_kg,
                SUM(CASE WHEN Tipo_Certificacao = 3 THEN Tonelada ELSE 0 END) as peso_pefc_kg,
                SUM(Tonelada * Perc_Alegacao / 100) as peso_certificado_kg,
                SUM(Tonelada * (100 - Perc_Alegacao) / 100) as peso_controlado_kg,
                SUM(Tonelada * Perc_Alegacao) / SUM(Tonelada) as media_alegacao,
                SUM(CASE WHEN Perc_Alegacao = 100 THEN 1 ELSE 0 END) as cargas_100_cert,
                SUM(CASE WHEN Perc_Alegacao BETWEEN 1 AND 99 THEN 1 ELSE 0 END) as cargas_parcial,
                SUM(CASE WHEN Fatura IS NOT NULL AND Fatura != '' THEN Tonelada ELSE 0 END) as peso_faturado_kg
            FROM tblrolaria 
            $where
            GROUP BY Fornecedores
            ORDER BY total_peso_kg DESC
            LIMIT ?";
    
    $params[] = $limit;
    $types .= "i";
    
    $stmt = $link->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    
    return $stmt->get_result();
}

// Função para estatísticas por produto
function getEstatisticasPorProduto($link, $data_inicio = null, $data_fim = null, $limit = 10) {
    $where = "WHERE Estado = 1 AND Tipo_Certificacao > 1";
    $params = [];
    $types = "";
    
    if ($data_inicio && $data_fim) {
        $where .= " AND Data BETWEEN ? AND ?";
        $params[] = $data_inicio;
        $params[] = $data_fim;
        $types .= "ss";
    }
    
    $sql = "SELECT 
                Produto,
                COUNT(*) as total_cargas,
                SUM(Tonelada) as total_peso_kg,
                SUM(Tonelada * Perc_Alegacao / 100) as peso_certificado_kg,
                SUM(Tonelada * (100 - Perc_Alegacao) / 100) as peso_controlado_kg,
                AVG(Perc_Alegacao) as media_alegacao,
                COUNT(DISTINCT Fornecedores) as fornecedores_distintos
            FROM tblrolaria 
            $where
            GROUP BY Produto
            ORDER BY total_peso_kg DESC
            LIMIT ?";
    
    $params[] = $limit;
    $types .= "i";
    
    $stmt = $link->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    
    return $stmt->get_result();
}

// Função para distribuição de alegação
function getDistribuicaoAlegacao($link, $data_inicio = null, $data_fim = null) {
    $where = "WHERE Estado = 1 AND Tipo_Certificacao > 1";
    $params = [];
    $types = "";
    
    if ($data_inicio && $data_fim) {
        $where .= " AND Data BETWEEN ? AND ?";
        $params[] = $data_inicio;
        $params[] = $data_fim;
        $types .= "ss";
    }
    
    $sql = "SELECT 
                CASE 
                    WHEN Perc_Alegacao = 100 THEN '100% (Totalmente Certificada)'
                    WHEN Perc_Alegacao >= 75 THEN '75% - 99%'
                    WHEN Perc_Alegacao >= 50 THEN '50% - 74%'
                    WHEN Perc_Alegacao >= 25 THEN '25% - 49%'
                    WHEN Perc_Alegacao >= 1 THEN '1% - 24%'
                    ELSE '0% (Totalmente Controlada)'
                END as faixa,
                COUNT(*) as total_cargas,
                SUM(Tonelada) as total_peso_kg,
                AVG(Perc_Alegacao) as media_faixa
            FROM tblrolaria 
            $where
            GROUP BY faixa
            ORDER BY MIN(Perc_Alegacao) DESC";
    
    if (count($params) > 0) {
        $stmt = $link->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $link->query($sql);
    }
    
    return $result;
}

// Função para top fornecedores certificados
function getTopFornecedoresCertificados($link, $data_inicio = null, $data_fim = null, $limit = 10) {
    $where = "WHERE Estado = 1 AND Tipo_Certificacao > 1 AND Perc_Alegacao = 100";
    $params = [];
    $types = "";
    
    if ($data_inicio && $data_fim) {
        $where .= " AND Data BETWEEN ? AND ?";
        $params[] = $data_inicio;
        $params[] = $data_fim;
        $types .= "ss";
    }
    
    $sql = "SELECT 
                Fornecedores,
                COUNT(*) as total_cargas,
                SUM(Tonelada) as total_peso_kg,
                SUM(CASE WHEN Tipo_Certificacao = 2 THEN Tonelada ELSE 0 END) as peso_fsc_kg,
                SUM(CASE WHEN Tipo_Certificacao = 3 THEN Tonelada ELSE 0 END) as peso_pefc_kg
            FROM tblrolaria 
            $where
            GROUP BY Fornecedores
            ORDER BY total_peso_kg DESC
            LIMIT ?";
    
    $params[] = $limit;
    $types .= "i";
    
    $stmt = $link->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    
    return $stmt->get_result();
}

// Processar requisições AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    header('Content-Type: application/json');
    
    // Rate limiting
    $client_ip = $_SERVER['REMOTE_ADDR'];
    $action = $_POST['action'] ?? 'default';
    
    if (!checkRateLimit($client_ip, $action, 20, 60)) {
        http_response_code(429);
        echo json_encode([
            'success' => false, 
            'message' => 'Muitas requisições. Por favor, aguarde um momento.'
        ]);
        exit;
    }
    
    try {
        $data_inicio = $_POST['data_inicio'] ?? null;
        $data_fim = $_POST['data_fim'] ?? null;
        $tipo_grafico = $_POST['tipo_grafico'] ?? 'diario';
        
        // Validar datas
        validarDatas($data_inicio, $data_fim);
        
        switch ($action) {
            case 'get_estatisticas_gerais':
                $stats = getEstatisticasGerais($link, $data_inicio, $data_fim);
                echo json_encode(['success' => true, 'data' => $stats]);
                break;
            
            case 'get_evolucao_produtos':
                $tipo = $_POST['tipo_grafico'] ?? 'diario';
                $limit_produtos = min(20, intval($_POST['limit_produtos'] ?? 10));
                $evolucao = getEvolucaoPorProdutos($link, $data_inicio, $data_fim, $tipo, $limit_produtos);
                echo json_encode(['success' => true, 'data' => $evolucao]);
                break;
                
            case 'get_estatisticas_fornecedores':
                $fornecedores = getEstatisticasPorFornecedor($link, $data_inicio, $data_fim);
                $data = [];
                while ($row = $fornecedores->fetch_assoc()) {
                    $data[] = $row;
                }
                echo json_encode(['success' => true, 'data' => $data]);
                break;
                
            case 'get_estatisticas_produtos':
                $produtos = getEstatisticasPorProduto($link, $data_inicio, $data_fim);
                $data = [];
                while ($row = $produtos->fetch_assoc()) {
                    $data[] = $row;
                }
                echo json_encode(['success' => true, 'data' => $data]);
                break;
                
            case 'get_distribuicao_alegacao':
                $distribuicao = getDistribuicaoAlegacao($link, $data_inicio, $data_fim);
                $data = [];
                while ($row = $distribuicao->fetch_assoc()) {
                    $data[] = $row;
                }
                echo json_encode(['success' => true, 'data' => $data]);
                break;
                
            case 'get_top_fornecedores_certificados':
                $top = getTopFornecedoresCertificados($link, $data_inicio, $data_fim);
                $data = [];
                while ($row = $top->fetch_assoc()) {
                    $data[] = $row;
                }
                echo json_encode(['success' => true, 'data' => $data]);
                break;
                
            case 'get_ano_disponivel':
                $sql = "SELECT DISTINCT YEAR(Data) as ano FROM tblrolaria WHERE Estado = 1 AND Tipo_Certificacao > 1 ORDER BY ano DESC LIMIT 10";
                $result = $link->query($sql);
                $anos = [];
                while ($row = $result->fetch_assoc()) {
                    $anos[] = $row['ano'];
                }
                echo json_encode(['success' => true, 'data' => $anos]);
                break;
                
            default:
                echo json_encode(['success' => false, 'message' => 'Ação não reconhecida']);
        }
    } catch (Exception $e) {
        logError("Erro na requisição AJAX", [
            'action' => $action ?? 'unknown',
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        
        echo json_encode([
            'success' => false, 
            'message' => 'Erro interno. Contate o administrador.',
            'debug' => APP_ENV === 'dev' ? $e->getMessage() : null
        ]);
    }
    exit;
}

// Buscar anos disponíveis
$anos_disponiveis = [];
$sql_anos = "SELECT DISTINCT YEAR(Data) as ano FROM tblrolaria WHERE Estado = 1 AND Tipo_Certificacao > 1 ORDER BY ano DESC LIMIT 10";
$result_anos = $link->query($sql_anos);
while ($row = $result_anos->fetch_assoc()) {
    $anos_disponiveis[] = $row['ano'];
}

$ano_atual = date('Y');

// Criar diretório de logs se não existir
if (!is_dir(__DIR__ . '/logs')) {
    mkdir(__DIR__ . '/logs', 0755, true);
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Estatísticas - Rolaria</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        .skip-link {
            position: absolute;
            top: -40px;
            left: 0;
            background: #007bff;
            color: white;
            padding: 8px;
            z-index: 100;
            text-decoration: none;
        }
        .skip-link:focus {
            top: 0;
        }
        
        .stat-card {
            background: var(--superficie);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.3s ease;
        }
        .stat-card:hover { transform: translateY(-5px); box-shadow: 0 5px 20px rgba(0,0,0,0.15); }
        .stat-icon { font-size: 2.5rem; color: #007bff; margin-bottom: 10px; }
        .stat-value { font-size: 2rem; font-weight: bold; color: var(--texto); }
        .stat-label { color: var(--texto-suave); font-size: 0.9rem; margin-top: 5px; }
        .stat-sub { font-size: 0.8rem; color: var(--texto-suave); margin-top: 5px; }
        .stat-period { font-size: 0.75rem; color: #28a745; margin-top: 8px; }
        
        .chart-container {
            background: var(--superficie);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .filter-bar {
            background: var(--superficie);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        /* Adicione ao final do estilo existente */
        #evolucaoProdutosChart {
            max-height: 350px;
            width: 100%;
        }

        /* Para telas menores, reduzir ainda mais */
        @media (max-width: 768px) {
            #evolucaoProdutosChart {
                max-height: 250px;
            }
            
            /* Ajustar legendas para não ocupar muito espaço */
            .chartjs-legend {
                font-size: 10px;
            }
        }

        /* Ajustar o container do gráfico */
        .chart-container canvas {
            max-height: 350px;
            width: 100% !important;
        }

        /* Melhorar a visualização da legenda */
        .chartjs-legend ul {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 10px;
        }

        .chartjs-legend li {
            margin-bottom: 5px;
        }
        
        .table-stats { font-size: 0.9rem; }
        .table-stats thead { background-color: var(--tema); color: white; }
        
        .badge-certified { background-color: #28a745; color: white; padding: 5px 10px; border-radius: 5px; }
        .badge-controlled { background-color: #ffc107; color: #333; padding: 5px 10px; border-radius: 5px; }
        .badge-fsc { background-color: #1b4332; color: white; padding: 5px 10px; border-radius: 5px; }
        .badge-pefc { background-color: #2d6a4f; color: white; padding: 5px 10px; border-radius: 5px; }
        
        .loading { display: none; position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); z-index: 9999; }
        .toast-container { position: fixed; top: 20px; right: 20px; z-index: 9999; }
        
        .legend-color { width: 20px; height: 20px; border-radius: 4px; display: inline-block; margin-right: 8px; }
        .info-box { background: linear-gradient(135deg, #1b4332 0%, #2d6a4f 100%); color: white; border-radius: 10px; padding: 15px; margin-bottom: 20px; }
        
        .progress-bar-custom { height: 40px; border-radius: 12px; }
        .btn-group-toggle .btn { border-radius: 20px; margin: 0 5px; }
        .btn-group-toggle .btn.active { background-color: #007bff; color: white; border-color: #007bff; }
        
        @media (max-width: 768px) {
            .stat-value { font-size: 1.2rem; }
            .chart-container { padding: 10px; }
            .table-stats { font-size: 0.75rem; }
            .row > [class*="col-"] { margin-bottom: 15px; }
            .filter-bar .col-md-3, 
            .filter-bar .col-md-2 { 
                margin-bottom: 10px; 
            }
        }
        
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fadeInUp { animation: fadeInUp 0.5s ease; }
        
        *:focus {
            outline: 2px solid #007bff;
            outline-offset: 2px;
        }
        
        .btn:focus-visible, 
        .form-control:focus-visible,
        .form-select:focus-visible {
            outline: 2px solid #007bff;
            outline-offset: 2px;
        }
        
        .chartjs-tooltip {
            opacity: 1;
            background: rgba(0, 0, 0, 0.9);
            color: white;
            border-radius: 8px;
            padding: 10px 15px;
            font-size: 12px;
            pointer-events: none;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
            z-index: 1000;
        }
    </style>
</head>
<body>
    <a href="#main-content" class="skip-link">Pular para conteúdo principal</a>
    <?php include "menu.php"; ?>
    
    <div class="main-container" id="main-content" tabindex="-1">
        <div class="container-fluid">
            <!-- Cabeçalho -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2><i class="fas fa-chart-line" aria-hidden="true"></i> Estatísticas de Rolaria</h2>
                    <p class="text-muted mb-0">Análise dinâmica de cargas certificadas (FSC/PEFC)</p>
                </div>
                <div>
                    <small class="text-muted">
                        <i class="fas fa-sync-alt" aria-hidden="true"></i> Atualização automática a cada 5 min
                    </small>
                </div>
            </div>
            
            <!-- Filtros -->
            <div class="filter-bar">
                <div class="row">
                    <div class="col-md-3">
                        <label class="form-label" for="periodoSelect">
                            <i class="fas fa-calendar-alt" aria-hidden="true"></i> Período
                        </label>
                        <select class="form-select" id="periodoSelect" aria-label="Selecionar período">
                            <option value="12meses">Últimos 12 meses</option>
                            <option value="6meses">Últimos 6 meses</option>
                            <option value="3meses">Últimos 3 meses</option>
                            <option value="1mes">Últimos 30 dias</option>
                            <option value="hoje">Hoje</option>
                            <option value="mesatual" selected>Mês atual</option>
                            <option value="ano_atual">Ano atual</option>
                            <option value="todo_periodo">Todo período</option>
                            <option value="personalizado">Personalizado</option>
                        </select>
                    </div>
                    <div class="col-md-2" id="dataInicioDiv" style="display: none;">
                        <label class="form-label" for="dataInicio">Data Início</label>
                        <input type="date" class="form-control" id="dataInicio" aria-label="Data de início">
                    </div>
                    <div class="col-md-2" id="dataFimDiv" style="display: none;">
                        <label class="form-label" for="dataFim">Data Fim</label>
                        <input type="date" class="form-control" id="dataFim" aria-label="Data de fim">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="tipoGraficoSelect">
                            <i class="fas fa-chart-bar" aria-hidden="true"></i> Tipo Gráfico
                        </label>
                        <select class="form-select" id="tipoGraficoSelect" aria-label="Tipo de gráfico">
                            <option value="diario">Diário</option>
                            <option value="semanal">Semanal</option>
                            <option value="mensal">Mensal</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <button class="btn btn-primary w-100" id="btnAplicarFiltros" aria-label="Aplicar filtros aos dados">
                            <i class="fas fa-sync-alt" aria-hidden="true"></i> Aplicar Filtros
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Cards de Estatísticas Gerais -->
            <div class="row">
                <div class="col-md-3">
                    <div class="stat-card text-center">
                        <div class="stat-icon"><i class="fas fa-truck" aria-hidden="true"></i></div>
                        <div class="stat-value" id="totalCargas">-</div>
                        <div class="stat-label">Total de Cargas</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card text-center">
                        <div class="stat-icon"><i class="fas fa-weight-hanging" aria-hidden="true"></i></div>
                        <div class="stat-value" id="totalPeso">-</div>
                        <div class="stat-label">Peso Total (Toneladas)</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card text-center">
                        <div class="stat-icon"><i class="fas fa-building" aria-hidden="true"></i></div>
                        <div class="stat-value" id="totalFornecedores">-</div>
                        <div class="stat-label">Fornecedores Ativos</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card text-center">
                        <div class="stat-icon"><i class="fas fa-chart-pie" aria-hidden="true"></i></div>
                        <div class="stat-value" id="mediaAlegacao">-</div>
                        <div class="stat-label">Média de Alegação</div>
                        <div class="stat-period" id="periodoInfo"></div>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-4">
                    <div class="stat-card text-center">
                        <div class="stat-icon"><i class="fas fa-certificate" style="color: #28a745;" aria-hidden="true"></i></div>
                        <div class="stat-value" id="pesoCertificado">-</div>
                        <div class="stat-label">Material Certificado (Ton)</div>
                        <div class="stat-sub" id="percCertificado"></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card text-center">
                        <div class="stat-icon"><i class="fas fa-balance-scale" style="color: #ffc107;" aria-hidden="true"></i></div>
                        <div class="stat-value" id="pesoControlado">-</div>
                        <div class="stat-label">Material Controlado (Ton)</div>
                        <div class="stat-sub" id="percControlado"></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card text-center">
                        <div class="stat-icon"><i class="fas fa-file-invoice" aria-hidden="true"></i></div>
                        <div class="stat-value" id="percFaturadas">-</div>
                        <div class="stat-label">Taxa de Faturação</div>
                        <div class="stat-sub" id="faturadasDetalhe"></div>
                    </div>
                </div>
            </div>
            
            <!-- Barra de composição geral -->
            <div class="chart-container">
                <h5><i class="fas fa-chart-pie" aria-hidden="true"></i> Composição Geral: Certificado vs Controlado</h5>
                <div class="progress progress-bar-custom" style="height: 40px;">
                    <div id="progressCertificado" class="progress-bar bg-success" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
                        <span id="progressCertificadoText">0%</span>
                    </div>
                    <div id="progressControlado" class="progress-bar bg-warning" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
                        <span id="progressControladoText">0%</span>
                    </div>
                </div>
                <div class="row mt-3 text-center">
                    <div class="col-6">
                        <span class="badge-certified" role="status"><i class="fas fa-certificate" aria-hidden="true"></i> Certificado</span>
                    </div>
                    <div class="col-6">
                        <span class="badge-controlled" role="status"><i class="fas fa-balance-scale" aria-hidden="true"></i> Controlado</span>
                    </div>
                </div>
            </div>
            
            <!-- Gráfico de Evolução Temporal por Produtos -->
            <div class="row">
                <div class="col-md-12">
                    <div class="chart-container">
                        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap">
                            <h5><i class="fas fa-chart-bar" aria-hidden="true"></i> Evolução Temporal por Produtos (<span id="tipoEvolucaoLabel">Diário</span>)</h5>
                            <div class="d-flex align-items-center mt-2 mt-sm-0">
                                <label class="me-2" for="limiteProdutos">Top produtos:</label>
                                <select id="limiteProdutos" class="form-select form-select-sm" style="width: auto;">
                                    <option value="5">5</option>
                                    <option value="10" selected>10</option>
                                    <option value="15">15</option>
                                    <option value="20">20</option>
                                </select>
                            </div>
                        </div>
                        <!-- Altura reduzida de 400 para 300 -->
                        <canvas id="evolucaoProdutosChart" height="300" aria-label="Gráfico de evolução temporal por produtos" role="img" style="max-height: 300px;"></canvas>
                        <div class="mt-3 text-muted small">
                            <i class="fas fa-info-circle"></i> Passe o mouse sobre as barras para ver detalhes de peso total, certificado e controlado. Clique numa barra para mais detalhes.
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6">
                    <div class="chart-container">
                        <h5><i class="fas fa-chart-pie" aria-hidden="true"></i> Distribuição FSC vs PEFC</h5>
                        <canvas id="distribuicaoTipoChart" height="250" aria-label="Gráfico de distribuição FSC vs PEFC" role="img"></canvas>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="chart-container">
                        <h5><i class="fas fa-chart-bar" aria-hidden="true"></i> Distribuição por Faixa de Alegação</h5>
                        <canvas id="alegacaoChart" height="250" aria-label="Gráfico de distribuição por faixa de alegação" role="img"></canvas>
                    </div>
                </div>
            </div>
            
            <!-- Tabela de Fornecedores -->
            <div class="row">
                <div class="col-md-12">
                    <div class="chart-container">
                        <h5><i class="fas fa-trophy" aria-hidden="true"></i> Top 20 Fornecedores</h5>
                        <div class="table-responsive">
                            <table class="table table-striped table-stats" aria-label="Tabela de top fornecedores">
                                <thead>
                                    <tr>
                                        <th scope="col">Fornecedor</th>
                                        <th scope="col">Cargas</th>
                                        <th scope="col">Peso Total (ton)</th>
                                        <th scope="col">FSC (ton)</th>
                                        <th scope="col">PEFC (ton)</th>
                                        <th scope="col">Certificado (ton)</th>
                                        <th scope="col">Controlado (ton)</th>
                                        <th scope="col">% Certificado</th>
                                        <th scope="col">Alegação Média</th>
                                    </tr>
                                </thead>
                                <tbody id="fornecedoresBody">
                                    <tr><td colspan="9" class="text-center">Carregando...</td></tr>
                                </tbody>
                              </table>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Tabelas de detalhe -->
            <div class="row">
                <div class="col-md-6">
                    <div class="chart-container">
                        <h5><i class="fas fa-boxes" aria-hidden="true"></i> Top Produtos</h5>
                        <div class="table-responsive">
                            <table class="table table-stats" aria-label="Tabela de top produtos">
                                <thead>
                                    <tr>
                                        <th scope="col">Produto</th>
                                        <th scope="col">Cargas</th>
                                        <th scope="col">Peso (ton)</th>
                                        <th scope="col">Certificado</th>
                                        <th scope="col">Controlado</th>
                                        <th scope="col">% Certif.</th>
                                        <th scope="col">Fornecedores</th>
                                    </tr>
                                </thead>
                                <tbody id="produtosBody">
                                    <tr><td colspan="7" class="text-center">Carregando...</td></tr>
                                </tbody>
                              </table>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="chart-container">
                        <h5><i class="fas fa-medal" aria-hidden="true"></i> Top Fornecedores 100% Certificados</h5>
                        <div class="table-responsive">
                            <table class="table table-stats" aria-label="Tabela de top fornecedores certificados">
                                <thead>
                                    <tr>
                                        <th scope="col">Fornecedor</th>
                                        <th scope="col">Cargas</th>
                                        <th scope="col">Peso Total (ton)</th>
                                        <th scope="col">FSC (ton)</th>
                                        <th scope="col">PEFC (ton)</th>
                                    </tr>
                                </thead>
                                <tbody id="topCertificadosBody">
                                    <tr><td colspan="5" class="text-center">Carregando...</td></tr>
                                </tbody>
                              </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="toast-container" role="status" aria-live="polite"></div>
    <div class="loading" role="status" aria-label="Carregando">
        <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;"></div>
        <span class="sr-only">Carregando dados...</span>
    </div>
    
    <script>
        let charts = {};
        let currentDataInicio = null;
        let currentDataFim = null;
        let debounceTimer;
        let refreshInterval;
        
        function showToast(title, message, type = 'success') {
            const toastHtml = `
                <div class="toast align-items-center text-white bg-${type === 'success' ? 'success' : type === 'danger' ? 'danger' : 'warning'} border-0 show" role="alert" aria-live="assertive">
                    <div class="d-flex">
                        <div class="toast-body"><strong>${title}</strong><br>${message}</div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Fechar"></button>
                    </div>
                </div>
            `;
            $('.toast-container').append(toastHtml);
            const toast = $('.toast').last();
            setTimeout(() => { 
                toast.fadeOut(() => toast.remove()); 
            }, 5000);
        }
        
        function formatarNumeroPersonalizado(valor, decimais = 0) {
            if (valor === undefined || valor === null) return '0';
            
            let partes = valor.toFixed(decimais).split('.');
            let parteInteira = partes[0];
            let parteDecimal = partes[1] ? ',' + partes[1] : '';
            
            parteInteira = parteInteira.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
            
            return parteInteira + parteDecimal;
        }
        
        function formatarPeso(kg) {
            let toneladas = kg / 1000;
            if (toneladas === Math.floor(toneladas)) {
                return formatarNumeroPersonalizado(toneladas, 0) + ' t';
            }
            return formatarNumeroPersonalizado(toneladas, 1) + ' t';
        }
        
        function formatarNumero(num) {
            return formatarNumeroPersonalizado(num, 0);
        }
        
        function formatarPercentual(valor) {
            return formatarNumeroPersonalizado(valor, 1) + '%';
        }
        
        function formatarData(data) {
            if (!data) return '';
            return new Date(data).toLocaleDateString('pt-PT');
        }
        
        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        function carregarEstatisticasGerais(dataInicio, dataFim) {
            return $.ajax({
                url: window.location.href,
                method: 'POST',
                data: { action: 'get_estatisticas_gerais', data_inicio: dataInicio, data_fim: dataFim },
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    if (response.success) {
                        const d = response.data;
                        
                        $('#totalCargas').text(formatarNumero(d.total_cargas || 0));
                        $('#totalPeso').text(formatarPeso(d.total_peso_kg || 0));
                        $('#totalFornecedores').text(formatarNumero(d.total_fornecedores || 0));
                        
                        const mediaAleg = (d.media_alegacao_ponderada || 0);
                        $('#mediaAlegacao').text(formatarPercentual(mediaAleg));
                        
                        if (d.primeira_data && d.ultima_data) {
                            $('#periodoInfo').text(`${formatarData(d.primeira_data)} - ${formatarData(d.ultima_data)}`);
                        }
                        
                        const pesoCertKg = d.peso_certificado_kg || 0;
                        const pesoContKg = d.peso_controlado_kg || 0;
                        const percCert = d.total_peso_kg > 0 ? ((pesoCertKg / d.total_peso_kg) * 100) : 0;
                        const percCont = d.total_peso_kg > 0 ? ((pesoContKg / d.total_peso_kg) * 100) : 0;
                        
                        $('#pesoCertificado').text(formatarPeso(pesoCertKg));
                        $('#percCertificado').text(formatarPercentual(percCert));
                        $('#pesoControlado').text(formatarPeso(pesoContKg));
                        $('#percControlado').text(formatarPercentual(percCont));
                        
                        $('#progressCertificado').css('width', percCert + '%');
                        $('#progressCertificadoText').text(formatarPercentual(percCert) + ' Certificado');
                        $('#progressCertificado').attr('aria-valuenow', percCert);
                        $('#progressControlado').css('width', percCont + '%');
                        $('#progressControladoText').text(formatarPercentual(percCont) + ' Controlado');
                        $('#progressControlado').attr('aria-valuenow', percCont);
                        
                        const percFat = d.total_cargas > 0 ? ((d.total_faturadas / d.total_cargas) * 100) : 0;
                        $('#percFaturadas').text(formatarPercentual(percFat));
                        $('#faturadasDetalhe').text(`${formatarNumero(d.total_faturadas)} / ${formatarNumero(d.total_cargas)} cargas`);
                        
                        atualizarGraficoDistribuicao(d);
                    }
                },
                error: function(xhr) {
                    if (xhr.status === 429) {
                        showToast('Erro!', 'Muitas requisições. Aguarde um momento.', 'danger');
                    } else {
                        showToast('Erro!', 'Falha ao carregar estatísticas gerais', 'danger');
                    }
                }
            });
        }
        
        function atualizarGraficoDistribuicao(dados) {
            const ctx = document.getElementById('distribuicaoTipoChart').getContext('2d');
            if (charts.distribuicaoTipo) charts.distribuicaoTipo.destroy();
            
            const pesoFsc = (dados.total_peso_fsc_kg || 0) / 1000;
            const pesoPefc = (dados.total_peso_pefc_kg || 0) / 1000;
            
            charts.distribuicaoTipo = new Chart(ctx, {
                type: 'pie',
                data: {
                    labels: ['FSC', 'PEFC'],
                    datasets: [{
                        data: [pesoFsc, pesoPefc],
                        backgroundColor: ['#1b4332', '#2d6a4f'],
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    plugins: {
                        legend: { position: 'bottom' },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const label = context.label || '';
                                    const value = context.raw || 0;
                                    const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                    const percentage = total > 0 ? ((value / total) * 100) : 0;
                                    return `${label}: ${formatarNumeroPersonalizado(value, 1)} t (${formatarPercentual(percentage)})`;
                                }
                            }
                        }
                    }
                }
            });
        }
        
        function carregarEvolucaoProdutos(dataInicio, dataFim, tipo, limiteProdutos = 10) {
            return $.ajax({
                url: window.location.href,
                method: 'POST',
                data: { 
                    action: 'get_evolucao_produtos', 
                    data_inicio: dataInicio, 
                    data_fim: dataFim, 
                    tipo_grafico: tipo,
                    limit_produtos: limiteProdutos
                },
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    if (response.success && response.data.periodos && response.data.periodos.length > 0) {
                        const ctx = document.getElementById('evolucaoProdutosChart').getContext('2d');
                        if (charts.evolucaoProdutos) charts.evolucaoProdutos.destroy();
                        
                        const dados = response.data;
                        const produtos = dados.produtos;
                        const periodos = dados.periodos;
                        
                        const cores = [
                            '#4e79a7', '#f28e2b', '#e15759', '#76b7b2', '#59a14f',
                            '#edc948', '#b07aa1', '#ff9da7', '#9c755f', '#bab0ac',
                            '#8cd17d', '#ffd700', '#ff6b6b', '#4ecdc4', '#45b7d1',
                            '#96ceb4', '#ffeaa7', '#dfe6e9', '#fd79a8', '#a29bfe'
                        ];
                        
                        const datasets = [];
                        produtos.forEach((produto, index) => {
                            const dadosProduto = periodos.map(periodo => {
                                const periodoData = dados.dados[periodo];
                                return periodoData && periodoData.produtos[produto] ? periodoData.produtos[produto].total : 0;
                            });
                            
                            datasets.push({
                                label: produto.length > 25 ? produto.substring(0, 23) + '...' : produto,
                                data: dadosProduto,
                                backgroundColor: cores[index % cores.length],
                                borderColor: cores[index % cores.length],
                                borderWidth: 1,
                                stack: 'produtos',
                                customData: periodos.map(periodo => {
                                    const periodoData = dados.dados[periodo];
                                    return periodoData && periodoData.produtos[produto] ? {
                                        total: periodoData.produtos[produto].total,
                                        certificado: periodoData.produtos[produto].certificado,
                                        controlado: periodoData.produtos[produto].controlado,
                                        nome_completo: produto
                                    } : null;
                                })
                            });
                        });
                        
                        const labels = periodos.map(periodo => {
                            const periodoData = dados.dados[periodo];
                            if (response.data.tipo === 'semanal') {
                                return periodoData ? periodoData.label : periodo;
                            } else if (response.data.tipo === 'mensal') {
                                return periodoData ? periodoData.label : periodo;
                            }
                            return periodoData ? periodoData.label : periodo;
                        });
                        
                        charts.evolucaoProdutos = new Chart(ctx, {
                            type: 'bar',
                            data: {
                                labels: labels,
                                datasets: datasets
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: true,
                                interaction: {
                                    mode: 'index',
                                    intersect: false
                                },
                                plugins: {
                                    tooltip: {
                                        callbacks: {
                                            title: function(tooltipItems) {
                                                // Título mais simples
                                                return `📅 ${tooltipItems[0].label}`;
                                            },
                                            label: function(context) {
                                                // Mostrar apenas o total do produto
                                                const produto = context.dataset.label;
                                                const valor = context.raw;
                                                
                                                if (valor > 0) {
                                                    return `${produto}: ${formatarNumeroPersonalizado(valor, 1)} t`;
                                                }
                                                return null;
                                            },
                                            afterBody: function(tooltipItems) {
                                                if (tooltipItems.length === 0) return [];
                                                
                                                const periodoIndex = tooltipItems[0].dataIndex;
                                                const periodoKey = periodos[periodoIndex];
                                                const periodoData = dados.dados[periodoKey];
                                                
                                                if (!periodoData) return [];
                                                
                                                const totalPeriodo = periodoData.totais.total;
                                                const totalCertificado = periodoData.totais.certificado;
                                                const totalControlado = periodoData.totais.controlado;
                                                
                                                if (totalPeriodo === 0) return [];
                                                
                                                const percCert = (totalCertificado / totalPeriodo) * 100;
                                                
                                                // Retornar apenas totais do período
                                                return [
                                                    '',
                                                    '──────────────',
                                                    `📊 TOTAL: ${formatarNumeroPersonalizado(totalPeriodo, 1)} t`,
                                                    `   ✅ Certificada: ${formatarNumeroPersonalizado(totalCertificado, 1)} t (${formatarPercentual(percCert)})`,
                                                    `   📦 Controlada: ${formatarNumeroPersonalizado(totalControlado, 1)} t`
                                                ];
                                            }
                                        },
                                        bodySpacing: 4,
                                        footerSpacing: 0,
                                        padding: 8
                                    },
                                    legend: {
                                        position: 'bottom',
                                        labels: {
                                            boxWidth: 12,
                                            font: { size: 10 }
                                        },
                                        maxHeight: 80
                                    }
                                },
                                scales: {
                                    x: {
                                        stacked: true,
                                        title: {
                                            display: true,
                                            text: response.data.tipo === 'diario' ? 'Data' : (response.data.tipo === 'semanal' ? 'Semana' : 'Mês'),
                                            font: { weight: 'bold', size: 11 }
                                        },
                                        ticks: {
                                            maxRotation: 45,
                                            minRotation: 45,
                                            autoSkip: true,
                                            maxTicksLimit: 8,
                                            font: { size: 10 }
                                        }
                                    },
                                    y: {
                                        stacked: true,
                                        title: {
                                            display: true,
                                            text: 'Toneladas',
                                            font: { weight: 'bold', size: 11 }
                                        },
                                        ticks: {
                                            callback: function(value) {
                                                return formatarNumeroPersonalizado(value, 0);
                                            },
                                            font: { size: 10 }
                                        }
                                    }
                                },
                                layout: {
                                    padding: {
                                        left: 10,
                                        right: 10,
                                        top: 10,
                                        bottom: 10
                                    }
                                }
                            }
                        });
                    } else {
                        const ctx = document.getElementById('evolucaoProdutosChart').getContext('2d');
                        if (charts.evolucaoProdutos) charts.evolucaoProdutos.destroy();
                        
                        charts.evolucaoProdutos = new Chart(ctx, {
                            type: 'bar',
                            data: {
                                labels: ['Sem dados'],
                                datasets: [{
                                    label: 'Nenhum dado disponível para o período selecionado',
                                    data: [0],
                                    backgroundColor: '#ccc'
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: true,
                                plugins: {
                                    tooltip: { enabled: false }
                                }
                            }
                        });
                    }
                },
                error: function() {
                    showToast('Erro!', 'Falha ao carregar dados de evolução por produtos', 'danger');
                }
            });
        }
        
        function carregarTopFornecedores(dataInicio, dataFim) {
            return $.ajax({
                url: window.location.href,
                method: 'POST',
                data: { action: 'get_estatisticas_fornecedores', data_inicio: dataInicio, data_fim: dataFim },
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    if (response.success && response.data.length > 0) {
                        const fornecedores = response.data.slice(0, 20);
                        
                        const ctx = document.getElementById('topFornecedoresChart');
                        if (ctx) {
                            // O gráfico de fornecedores foi removido, então não fazemos nada
                        }
                        
                        $('#fornecedoresBody').empty();
                        fornecedores.forEach(f => {
                            const percCert = f.total_peso_kg > 0 ? ((f.peso_certificado_kg / f.total_peso_kg) * 100) : 0;
                            $('#fornecedoresBody').append(`
                                <tr>
                                    <td><strong>${escapeHtml(f.Fornecedores)}</strong></td>
                                    <td>${formatarNumero(f.total_cargas)}</td>
                                    <td>${formatarNumeroPersonalizado(f.total_peso_kg / 1000, 1)}</td>
                                    <td>${formatarNumeroPersonalizado(f.peso_fsc_kg / 1000, 1)}</td>
                                    <td>${formatarNumeroPersonalizado(f.peso_pefc_kg / 1000, 1)}</td>
                                    <td><strong>${formatarNumeroPersonalizado(f.peso_certificado_kg / 1000, 1)}</strong></td>
                                    <td>${formatarNumeroPersonalizado(f.peso_controlado_kg / 1000, 1)}</td>
                                    <td>
                                        <div class="progress" style="height: 20px;">
                                            <div class="progress-bar bg-success" role="progressbar" style="width: ${percCert}%;">${formatarPercentual(percCert)}</div>
                                        </div>
                                    </td>
                                    <td>${f.media_alegacao ? formatarPercentual(f.media_alegacao) : '-'}</td>
                                </tr>
                            `);
                        });
                    }
                },
                error: function() {
                    showToast('Erro!', 'Falha ao carregar dados de fornecedores', 'danger');
                }
            });
        }
        
        function carregarEstatisticasProdutos(dataInicio, dataFim) {
            return $.ajax({
                url: window.location.href,
                method: 'POST',
                data: { action: 'get_estatisticas_produtos', data_inicio: dataInicio, data_fim: dataFim },
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    if (response.success && response.data.length > 0) {
                        $('#produtosBody').empty();
                        response.data.forEach(p => {
                            const percCert = p.total_peso_kg > 0 ? ((p.peso_certificado_kg / p.total_peso_kg) * 100) : 0;
                            $('#produtosBody').append(`
                                <tr>
                                    <td><strong>${escapeHtml(p.Produto || 'N/A')}</strong></td>
                                    <td>${formatarNumero(p.total_cargas)}</td>
                                    <td>${formatarNumeroPersonalizado(p.total_peso_kg / 1000, 1)}</td>
                                    <td>${formatarNumeroPersonalizado(p.peso_certificado_kg / 1000, 1)}</td>
                                    <td>${formatarNumeroPersonalizado(p.peso_controlado_kg / 1000, 1)}</td>
                                    <td>${formatarPercentual(percCert)}</td>
                                    <td>${p.fornecedores_distintos}</td>
                                </tr>
                            `);
                        });
                    }
                },
                error: function() {
                    showToast('Erro!', 'Falha ao carregar dados de produtos', 'danger');
                }
            });
        }
        
        function carregarDistribuicaoAlegacao(dataInicio, dataFim) {
            return $.ajax({
                url: window.location.href,
                method: 'POST',
                data: { action: 'get_distribuicao_alegacao', data_inicio: dataInicio, data_fim: dataFim },
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    if (response.success && response.data.length > 0) {
                        const ctx = document.getElementById('alegacaoChart').getContext('2d');
                        if (charts.alegacao) charts.alegacao.destroy();
                        
                        charts.alegacao = new Chart(ctx, {
                            type: 'bar',
                            data: {
                                labels: response.data.map(d => d.faixa),
                                datasets: [{
                                    label: 'Peso (t)',
                                    data: response.data.map(d => d.total_peso_kg / 1000),
                                    backgroundColor: '#6c757d',
                                    borderRadius: 5
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: true,
                                scales: {
                                    y: {
                                        ticks: {
                                            callback: function(value) {
                                                return formatarNumeroPersonalizado(value, 0);
                                            }
                                        }
                                    }
                                },
                                plugins: {
                                    tooltip: {
                                        callbacks: {
                                            label: function(context) {
                                                const d = response.data[context.dataIndex];
                                                return [
                                                    `Peso: ${formatarNumeroPersonalizado(d.total_peso_kg / 1000, 1)} t`,
                                                    `Cargas: ${formatarNumero(d.total_cargas)}`,
                                                    `Média: ${formatarPercentual(d.media_faixa)}`
                                                ];
                                            }
                                        }
                                    }
                                }
                            }
                        });
                    }
                },
                error: function() {
                    showToast('Erro!', 'Falha ao carregar distribuição de alegação', 'danger');
                }
            });
        }
        
        function carregarTopFornecedoresCertificados(dataInicio, dataFim) {
            return $.ajax({
                url: window.location.href,
                method: 'POST',
                data: { action: 'get_top_fornecedores_certificados', data_inicio: dataInicio, data_fim: dataFim },
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    if (response.success && response.data.length > 0) {
                        $('#topCertificadosBody').empty();
                        response.data.forEach(f => {
                            $('#topCertificadosBody').append(`
                                <tr>
                                    <td><strong>${escapeHtml(f.Fornecedores)}</strong></td>
                                    <td>${formatarNumero(f.total_cargas)}</td>
                                    <td>${formatarNumeroPersonalizado(f.total_peso_kg / 1000, 1)}</td>
                                    <td>${formatarNumeroPersonalizado(f.peso_fsc_kg / 1000, 1)}</td>
                                    <td>${formatarNumeroPersonalizado(f.peso_pefc_kg / 1000, 1)}</td>
                                </tr>
                            `);
                        });
                    }
                },
                error: function() {
                    showToast('Erro!', 'Falha ao carregar top fornecedores certificados', 'danger');
                }
            });
        }
        
        function aplicarFiltros() {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                const periodo = $('#periodoSelect').val();
                let dataInicio = null, dataFim = null;
                const hoje = new Date();
                const anoAtual = hoje.getFullYear();
                
                switch(periodo) {
                    case '12meses':
                        const data12 = new Date(hoje);
                        data12.setMonth(data12.getMonth() - 12);
                        dataInicio = data12.toISOString().split('T')[0];
                        dataFim = new Date().toISOString().split('T')[0];
                        break;
                    case '6meses':
                        const data6 = new Date(hoje);
                        data6.setMonth(data6.getMonth() - 6);
                        dataInicio = data6.toISOString().split('T')[0];
                        dataFim = new Date().toISOString().split('T')[0];
                        break;
                    case '3meses':
                        const data3 = new Date(hoje);
                        data3.setMonth(data3.getMonth() - 3);
                        dataInicio = data3.toISOString().split('T')[0];
                        dataFim = new Date().toISOString().split('T')[0];
                        break;
                    case '1mes':
                        const data1 = new Date(hoje);
                        data1.setMonth(data1.getMonth() - 1);
                        dataInicio = data1.toISOString().split('T')[0];
                        dataFim = new Date().toISOString().split('T')[0];
                        break;
                    case 'hoje':
                        dataInicio = hoje.toISOString().split('T')[0];
                        dataFim = hoje.toISOString().split('T')[0];
                        break;
                    case 'mesatual': {
    const ano = hoje.getFullYear();
    const mes = String(hoje.getMonth() + 1).padStart(2, '0');
    const dia = '01';
    dataInicio = `${ano}-${mes}-${dia}`;

    const diaHoje = String(hoje.getDate()).padStart(2, '0');
    dataFim = `${ano}-${mes}-${diaHoje}`;
    break;
}
                    case 'ano_atual':
                        dataInicio = `${anoAtual}-01-01`;
                        dataFim = `${anoAtual}-12-31`;
                        break;
                    case 'todo_periodo':
                        dataInicio = null;
                        dataFim = null;
                        break;
                    case 'personalizado':
                        dataInicio = $('#dataInicio').val();
                        dataFim = $('#dataFim').val();
                        break;
                }
                
                currentDataInicio = dataInicio;
                currentDataFim = dataFim;
                
                const tipoGrafico = $('#tipoGraficoSelect').val();
                const limiteProdutos = $('#limiteProdutos').val();
                const tipoTexto = tipoGrafico === 'diario' ? 'Diário' : (tipoGrafico === 'semanal' ? 'Semanal' : 'Mensal');
                $('#tipoEvolucaoLabel').text(tipoTexto);
                
                $('.loading').show();
                
                Promise.all([
                    carregarEstatisticasGerais(dataInicio, dataFim),
                    carregarEvolucaoProdutos(dataInicio, dataFim, tipoGrafico, limiteProdutos),
                    carregarTopFornecedores(dataInicio, dataFim),
                    carregarEstatisticasProdutos(dataInicio, dataFim),
                    carregarDistribuicaoAlegacao(dataInicio, dataFim),
                    carregarTopFornecedoresCertificados(dataInicio, dataFim)
                ]).then(() => { 
                    $('.loading').hide(); 
                    showToast('Sucesso!', 'Estatísticas atualizadas com o período selecionado', 'success');
                }).catch(() => {
                    $('.loading').hide();
                });
            }, 300);
        }
        
        $(document).ready(function() {
            $('#periodoSelect').change(function() {
                if ($(this).val() === 'personalizado') {
                    $('#dataInicioDiv, #dataFimDiv').show();
                } else {
                    $('#dataInicioDiv, #dataFimDiv').hide();
                    aplicarFiltros();
                }
            });
            
            $('#tipoGraficoSelect').change(function() {
                const tipo = $(this).val();
                const tipoTexto = tipo === 'diario' ? 'Diário' : (tipo === 'semanal' ? 'Semanal' : 'Mensal');
                $('#tipoEvolucaoLabel').text(tipoTexto);
                const limiteProdutos = $('#limiteProdutos').val();
                carregarEvolucaoProdutos(currentDataInicio, currentDataFim, tipo, limiteProdutos);
            });
            
            $('#limiteProdutos').change(function() {
                const tipoGrafico = $('#tipoGraficoSelect').val();
                const limiteProdutos = $(this).val();
                carregarEvolucaoProdutos(currentDataInicio, currentDataFim, tipoGrafico, limiteProdutos);
            });
            
            $('#btnAplicarFiltros').click(function() {
                if ($('#periodoSelect').val() === 'personalizado') {
                    if (!$('#dataInicio').val() || !$('#dataFim').val()) {
                        showToast('Aviso!', 'Selecione as datas de início e fim', 'warning');
                        return;
                    }
                    if ($('#dataInicio').val() > $('#dataFim').val()) {
                        showToast('Aviso!', 'Data inicial não pode ser maior que data final', 'warning');
                        return;
                    }
                }
                aplicarFiltros();
            });
            
            aplicarFiltros();
            
            refreshInterval = setInterval(() => { 
                if (!document.hidden) {
                    aplicarFiltros();
                }
            }, 300000);
            
            $(window).on('beforeunload', function() {
                if (refreshInterval) {
                    clearInterval(refreshInterval);
                }
            });
            
            $('a, button').on('click', function() {
                if ($(this).attr('href') === '#main-content') {
                    $('#main-content').focus();
                }
            });
        });
    </script>
</body>
</html>