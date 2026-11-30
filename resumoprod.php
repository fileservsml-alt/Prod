<?php
require_once "config.php";
checkAuth();

/**
 * Classe para gerenciar filtros de data
 */
class DateFilter {
    private $startDate;
    private $endDate;
    private $filterType;
    private $label;

    public function __construct($postData) {
        $this->filterType = isset($postData['filter_type']) ? $postData['filter_type'] : 'today';
        $this->setDateRange($postData);
    }

    private function setDateRange($postData) {
        $today = date('Y-m-d');
        
        switch ($this->filterType) {
            case 'today':
                $this->startDate = $today;
                $this->endDate = $today;
                $this->label = 'Hoje';
                break;
                
            case 'yesterday':
                $this->startDate = date('Y-m-d', strtotime('-1 day'));
                $this->endDate = $this->startDate;
                $this->label = 'Ontem';
                break;
                
            case 'this_week':
                $this->startDate = date('Y-m-d', strtotime('monday this week'));
                $this->endDate = $today;
                $this->label = 'Esta Semana';
                break;
                
            case 'this_month':
                $this->startDate = date('Y-m-01');
                $this->endDate = $today;
                $this->label = 'Este Mês';
                break;
                
            case 'last_month':
                $this->startDate = date('Y-m-01', strtotime('first day of last month'));
                $this->endDate = date('Y-m-t', strtotime('last day of last month'));
                $this->label = 'Mês Anterior';
                break;
                
            case 'this_year':
                $this->startDate = date('Y-01-01');
                $this->endDate = $today;
                $this->label = 'Este Ano';
                break;
                
            case 'total':
                $this->startDate = '1970-01-01';
                $this->endDate = $today;
                $this->label = 'Total Geral';
                break;
                
            case 'custom':
                $this->startDate = isset($postData['start_date']) ? $postData['start_date'] : $today;
                $this->endDate = isset($postData['end_date']) ? $postData['end_date'] : $today;
                $this->label = date('d/m/Y', strtotime($this->startDate)) . ' a ' . date('d/m/Y', strtotime($this->endDate));
                break;
                
            default:
                $this->startDate = $today;
                $this->endDate = $today;
                $this->label = 'Hoje';
        }
    }

    public function getStartDate() { return $this->startDate; }
    public function getEndDate() { return $this->endDate; }
    public function getLabel() { return $this->label; }
    public function getFilterType() { return $this->filterType; }
}

/**
 * Classe para estatísticas de produção
 */
class ProductionStats {
    private $link;
    private $dateFilter;
    private $data = [];

    public function __construct($link, DateFilter $dateFilter) {
        $this->link = $link;
        $this->dateFilter = $dateFilter;
        $this->loadData();
    }

    private function loadData() {
        $start = $this->dateFilter->getStartDate();
        $end = $this->dateFilter->getEndDate();
        
        $sql = "SELECT 
                    Mal_Partsize as medida,
                    Mal_Travsize as travamentos,
                    Part_qual as qualidade,
                    COUNT(*) as total_malotes,
                    DATE(created_at) as data_producao,
                    -- Cálculo do cúbico das peças (em mm³)
                    SUM(
                        IFNULL(Part_length, 0) * 
                        IFNULL(Part_width, 0) * 
                        IFNULL(Part_thick, 0) * 
                        IFNULL(Part_num, 0)
                    ) AS CubicoPecas,
                    -- Cálculo do cúbico dos travamentos (em mm³)
                    SUM(
                        IFNULL(Trav_length, 0) * 
                        IFNULL(Trav_width, 0) * 
                        IFNULL(Trav_thick, 0) * 
                        IFNULL(Trav_num, 0)
                    ) AS CubicoTravamentos,
                    m.site,
                    m.Linha
                FROM tblmalotes m
                WHERE DATE(created_at) BETWEEN ? AND ? 
                AND Estado != 0
                GROUP BY Mal_Partsize, Mal_Travsize, Part_qual, DATE(created_at), m.site, m.Linha";
        
        $stmt = $this->link->prepare($sql);
        $stmt->bind_param("ss", $start, $end);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $this->data['by_date'] = [];
        $this->data['by_measure'] = [];
        $this->data['by_quality'] = [1 => ['malotes' => 0, 'cubico' => 0], 2 => ['malotes' => 0, 'cubico' => 0]];
        $this->data['by_site'] = [];
        $this->data['by_line'] = [];
        $this->data['by_travamento'] = [];
        $this->data['total_malotes'] = 0;
        $this->data['total_cubico'] = 0;
        $this->data['days_count'] = 0;
        $this->data['cubico_pecas_total'] = 0;
        $this->data['cubico_travamentos_total'] = 0;
        
        while ($row = $result->fetch_assoc()) {
            // Converter para m³ (dividir por 1.000.000.000)
            $cubico_pecas = $row['CubicoPecas'] / 1000000000;
            $cubico_travamentos = $row['CubicoTravamentos'] / 1000000000;
            $cubico_total = $cubico_pecas + $cubico_travamentos;
            
            $date = $row['data_producao'];
            if (!isset($this->data['by_date'][$date])) {
                $this->data['by_date'][$date] = ['malotes' => 0, 'cubico' => 0];
                $this->data['days_count']++;
            }
            $this->data['by_date'][$date]['malotes'] += $row['total_malotes'];
            $this->data['by_date'][$date]['cubico'] += $cubico_total;
            
            // Por medida
            $medida = $row['medida'];
            if (!isset($this->data['by_measure'][$medida])) {
                $this->data['by_measure'][$medida] = ['malotes' => 0, 'cubico' => 0];
            }
            $this->data['by_measure'][$medida]['malotes'] += $row['total_malotes'];
            $this->data['by_measure'][$medida]['cubico'] += $cubico_total;
            
            // Por qualidade
            $qualidade = $row['qualidade'];
            $this->data['by_quality'][$qualidade]['malotes'] += $row['total_malotes'];
            $this->data['by_quality'][$qualidade]['cubico'] += $cubico_total;
            
            // Por fábrica
            $site = $row['site'];
            if (!isset($this->data['by_site'][$site])) {
                $this->data['by_site'][$site] = ['malotes' => 0, 'cubico' => 0, 'qualidade_1' => 0, 'qualidade_2' => 0];
            }
            $this->data['by_site'][$site]['malotes'] += $row['total_malotes'];
            $this->data['by_site'][$site]['cubico'] += $cubico_total;
            if ($qualidade == 1) {
                $this->data['by_site'][$site]['qualidade_1'] += $cubico_total;
            } else {
                $this->data['by_site'][$site]['qualidade_2'] += $cubico_total;
            }
            
            // Por linha
            $linha = $row['Linha'];
            if (!isset($this->data['by_line'][$linha])) {
                $this->data['by_line'][$linha] = ['malotes' => 0, 'cubico' => 0];
            }
            $this->data['by_line'][$linha]['malotes'] += $row['total_malotes'];
            $this->data['by_line'][$linha]['cubico'] += $cubico_total;
            
            // Por travamento - CORRIGIDO: agrupar apenas por tipo de travamento, sem qualidade
            $travamento = $row['travamentos'];
            if (!empty($travamento)) {
                if (!isset($this->data['by_travamento'][$travamento])) {
                    $this->data['by_travamento'][$travamento] = [
                        'malotes' => 0, 
                        'cubico' => 0,
                        'cubico_pecas' => 0,
                        'cubico_travamentos' => 0
                    ];
                }
                $this->data['by_travamento'][$travamento]['malotes'] += $row['total_malotes'];
                // CORREÇÃO: Somar apenas o cúbico dos travamentos, não o total
                $this->data['by_travamento'][$travamento]['cubico_travamentos'] += $cubico_travamentos;
                $this->data['by_travamento'][$travamento]['cubico'] += $cubico_travamentos;
                // Guardar também o cúbico das peças separadamente para referência
                $this->data['by_travamento'][$travamento]['cubico_pecas'] += $cubico_pecas;
            }
            
            // Totais gerais
            $this->data['total_malotes'] += $row['total_malotes'];
            $this->data['total_cubico'] += $cubico_total;
            $this->data['cubico_pecas_total'] += $cubico_pecas;
            $this->data['cubico_travamentos_total'] += $cubico_travamentos;
        }
        
        $stmt->close();
        $this->enrichData();
    }

    private function enrichData() {
        if (!empty($this->data['by_site'])) {
            $siteIds = array_keys($this->data['by_site']);
            $placeholders = implode(',', array_fill(0, count($siteIds), '?'));
            $sql = "SELECT siteID, site FROM tblsites WHERE siteID IN ($placeholders)";
            $stmt = $this->link->prepare($sql);
            $types = str_repeat('i', count($siteIds));
            $stmt->bind_param($types, ...$siteIds);
            $stmt->execute();
            $result = $stmt->get_result();
            $siteNames = [];
            while ($row = $result->fetch_assoc()) {
                $siteNames[$row['siteID']] = $row['site'];
            }
            $stmt->close();
            
            $new_by_site = [];
            foreach ($this->data['by_site'] as $id => $data) {
                $name = isset($siteNames[$id]) ? $siteNames[$id] : 'Fábrica não definida ' . $id;
                $new_by_site[$name] = $data;
            }
            $this->data['by_site'] = $new_by_site;
        }
        
        if (!empty($this->data['by_line'])) {
            $linhaIds = array_keys($this->data['by_line']);
            $placeholders = implode(',', array_fill(0, count($linhaIds), '?'));
            $sql = "SELECT linhaID, linha FROM tbllinha WHERE linhaID IN ($placeholders)";
            $stmt = $this->link->prepare($sql);
            $types = str_repeat('i', count($linhaIds));
            $stmt->bind_param($types, ...$linhaIds);
            $stmt->execute();
            $result = $stmt->get_result();
            $linhaNames = [];
            while ($row = $result->fetch_assoc()) {
                $linhaNames[$row['linhaID']] = $row['linha'];
            }
            $stmt->close();
            
            $new_by_line = [];
            foreach ($this->data['by_line'] as $id => $data) {
                $name = isset($linhaNames[$id]) ? $linhaNames[$id] : 'Linha não definida ' . $id;
                $new_by_line[$name] = $data;
            }
            $this->data['by_line'] = $new_by_line;
        }
    }

    public function getData() { return $this->data; }
    public function getTotalMalotes() { return $this->data['total_malotes']; }
    public function getTotalCubico() { return $this->data['total_cubico']; }
    public function getCubicoPecasTotal() { return $this->data['cubico_pecas_total']; }
    public function getCubicoTravamentosTotal() { return $this->data['cubico_travamentos_total']; }
    public function getQualidade1() { return $this->data['by_quality'][1]['cubico']; }
    public function getQualidade2() { return $this->data['by_quality'][2]['cubico']; }
    public function getQualidade1Percent() { 
        $total = $this->getTotalCubico();
        return $total > 0 ? ($this->getQualidade1() / $total * 100) : 0;
    }
    public function getQualidade2Percent() { 
        $total = $this->getTotalCubico();
        return $total > 0 ? ($this->getQualidade2() / $total * 100) : 0;
    }
    public function getSiteCount() { return count($this->data['by_site']); }
    public function getLineCount() { return count($this->data['by_line']); }
    public function getAvgCubicoPerMalote() {
        $total = $this->getTotalMalotes();
        return $total > 0 ? ($this->getTotalCubico() / $total) : 0;
    }
    public function getDailyAvg() {
        $days = $this->data['days_count'];
        return $days > 0 ? ($this->getTotalCubico() / $days) : 0;
    }
    public function getDailyAvgBySite($site) {
        $days = $this->data['days_count'];
        if ($days <= 0 || !isset($this->data['by_site'][$site])) {
            return 0;
        }
        return $this->data['by_site'][$site]['cubico'] / $days;
    }
    public function getTopMeasures($limit = 10) {
        $measures = $this->data['by_measure'];
        uasort($measures, function($a, $b) {
            return $b['cubico'] <=> $a['cubico'];
        });
        return array_slice($measures, 0, $limit, true);
    }
    public function getTopTravamentos($limit = 10) {
        $travamentos = $this->data['by_travamento'];
        uasort($travamentos, function($a, $b) {
            return $b['cubico_travamentos'] <=> $a['cubico_travamentos'];
        });
        return array_slice($travamentos, 0, $limit, true);
    }
    public function getSites() { return $this->data['by_site']; }
    public function getLines() { return $this->data['by_line']; }
    public function getQualities() { return $this->data['by_quality']; }
    public function getDailyData() { 
        ksort($this->data['by_date']);
        return $this->data['by_date']; 
    }
}

// ============================================
// PROCESSAMENTO PRINCIPAL
// ============================================
$dateFilter = new DateFilter($_POST);
$stats = new ProductionStats($link, $dateFilter);
$data = $stats->getData();

$filterLabel = $dateFilter->getLabel();
$filterType = $dateFilter->getFilterType();

$siteData = $stats->getSites();
$lineData = $stats->getLines();
$qualities = $stats->getQualities();
$totalCubico = $stats->getTotalCubico();

$hasSites = count($siteData) > 0;
$hasLines = count($lineData) > 0;
$hasData = $data['total_malotes'] > 0;

// Top 10 Medidas e Travamentos
$topMeasures = $stats->getTopMeasures(10);
$topTravamentos = $stats->getTopTravamentos(10);

// Preparar dados para JSON
$siteLabels = array_values(array_keys($siteData));
$siteValues = array_values(array_map(function($v) { return floatval(round($v['cubico'], 6)); }, $siteData));

$lineLabels = array_values(array_keys($lineData));
$lineValues = array_values(array_map(function($v) { return floatval(round($v['cubico'], 6)); }, $lineData));

$qualidade1 = floatval(round($stats->getQualidade1(), 6));
$qualidade2 = floatval(round($stats->getQualidade2(), 6));

$showDaily = $data['days_count'] > 1 && in_array($filterType, ['this_week', 'this_month', 'custom']);
$showMonthly = $data['days_count'] > 30 && in_array($filterType, ['this_year', 'total']);

// Dados diários
$dailyData = $stats->getDailyData();
$dailyLabels = array_keys($dailyData);
$dailyValues = array_values(array_map(function($v) { return floatval(round($v['cubico'], 6)); }, $dailyData));
$dailyLabelsFormatted = array_map(function($date) {
    return date('d/m', strtotime($date));
}, $dailyLabels);

// Dados mensais
$monthlyData = [];
if ($showMonthly) {
    foreach ($dailyData as $date => $values) {
        $month = date('Y-m', strtotime($date));
        if (!isset($monthlyData[$month])) {
            $monthlyData[$month] = 0;
        }
        $monthlyData[$month] += $values['cubico'];
    }
    ksort($monthlyData);
    $monthLabels = array_keys($monthlyData);
    $monthValues = array_values(array_map(function($v) { return floatval(round($v, 6)); }, $monthlyData));
    $monthLabelsFormatted = array_map(function($m) {
        $date = DateTime::createFromFormat('Y-m', $m);
        return $date ? $date->format('M/Y') : $m;
    }, $monthLabels);
}

// Totais para o resumo
$totalTravamentosCubico = $stats->getCubicoTravamentosTotal();

?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <title>Resumo de Produção</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #3498db;
            --success: #28a745;
            --danger: #dc3545;
            --warning: #ffc107;
            --info: #17a2b8;
        }
        
        * { box-sizing: border-box; }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--fundo);
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 3px solid var(--secondary);
        }
        
        .page-header h1 {
            color: var(--primary);
            margin: 0;
            font-size: 28px;
        }
        
        .filter-badge {
            background: var(--secondary);
            color: white;
            padding: 8px 18px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
        }
        
        .filter-form {
            background: var(--superficie);
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            margin-bottom: 25px;
        }
        
        .filter-form .row {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            align-items: flex-end;
        }
        
        .filter-form .form-group {
            flex: 1;
            min-width: 150px;
        }
        
        .filter-form label {
            display: block;
            font-weight: 600;
            font-size: 13px;
            color: #555;
            margin-bottom: 4px;
        }
        
        .filter-form select,
        .filter-form input[type="date"] {
            width: 100%;
            padding: 8px 12px;
            border: 2px solid var(--borda);
            border-radius: 6px;
            font-size: 14px;
            transition: border-color 0.3s;
        }
        
        .filter-form select:focus,
        .filter-form input[type="date"]:focus {
            border-color: var(--secondary);
            outline: none;
        }
        
        .filter-form .btn-primary {
            background: var(--secondary);
            color: white;
            border: none;
            padding: 8px 25px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s;
            height: 42px;
        }
        
        .filter-form .btn-primary:hover {
            background: #2980b9;
        }
        
        .filter-form .date-range {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .filter-form .date-range input {
            flex: 1;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: var(--superficie);
            border-radius: 10px;
            padding: 18px 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            text-align: center;
            transition: transform 0.2s;
            border-top: 4px solid var(--secondary);
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
        }
        
        .stat-card .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: var(--primary);
            margin: 8px 0 4px;
        }
        
        .stat-card .stat-label {
            font-size: 13px;
            color: var(--texto-suave);
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .stat-card .stat-sub {
            font-size: 12px;
            color: #aaa;
            margin-top: 4px;
        }
        
        .stat-card.quality-1 { border-top-color: var(--success); }
        .stat-card.quality-2 { border-top-color: var(--danger); }
        .stat-card.total { border-top-color: var(--primary); }
        .stat-card.info { border-top-color: var(--info); }
        .stat-card.warning { border-top-color: var(--warning); }
        
        .section {
            background: var(--superficie);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
        }
        
        .section-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f0f0f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .section-title .badge {
            font-size: 13px;
            font-weight: 600;
            padding: 4px 12px;
            border-radius: 12px;
            background: var(--secondary);
            color: white;
        }
        
        .section-title .badge-info {
            background: var(--info);
        }
        
        .table-responsive {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }
        
        table th {
            background: var(--primary);
            color: white;
            padding: 10px 12px;
            text-align: center;
            font-weight: 600;
            white-space: nowrap;
        }
        
        table td {
            padding: 8px 12px;
            text-align: center;
            border-bottom: 1px solid var(--borda);
        }
        
        table tr:hover td {
            background: var(--superficie-2);
        }
        
        table .quality-1 { background: #d4edda; }
        table .quality-2 { background: #f8d7da; }
        table .total-row { 
            background: var(--superficie-2) !important;
            font-weight: 700;
        }
        table .total-row td { border-top: 2px solid var(--primary); }
        
        .chart-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
            gap: 20px;
            margin-top: 15px;
        }
        
        .chart-card {
            background: var(--superficie);
            border-radius: 8px;
            padding: 15px;
            border: 1px solid var(--borda);
        }
        
        .chart-card h4 {
            text-align: center;
            font-size: 15px;
            color: var(--primary);
            margin-bottom: 12px;
        }
        
        .chart-card .chart-wrapper {
            position: relative;
            height: 280px;
            width: 100%;
        }
        
        .top-list {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
            margin-top: 10px;
        }
        
        .top-item {
            background: var(--superficie-2);
            border-radius: 6px;
            padding: 10px 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-left: 4px solid var(--secondary);
            margin-bottom: 6px;
            transition: all 0.2s;
        }
        
        .top-item:hover {
            background: var(--superficie-2);
            transform: translateX(5px);
        }
        
        .top-item .rank {
            font-weight: 700;
            color: var(--secondary);
            margin-right: 10px;
            min-width: 30px;
        }
        
        .top-item .name {
            flex: 1;
            font-weight: 500;
            font-size: 13px;
        }
        
        .top-item .value {
            font-weight: 700;
            color: var(--primary);
        }
        
        .top-item .percentage {
            font-size: 12px;
            color: var(--texto-suave);
            margin-left: 10px;
        }
        
        .top-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .top-header h5 {
            color: var(--primary);
            margin: 0;
        }
        
        .top-header .top-total {
            font-size: 13px;
            color: var(--texto-suave);
        }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .chart-grid { grid-template-columns: 1fr; }
            .top-list { grid-template-columns: 1fr; }
            .filter-form .row { flex-direction: column; }
            .filter-form .form-group { width: 100%; }
            .page-header { flex-direction: column; align-items: flex-start; gap: 10px; }
        }
        
        .no-data {
            color: var(--texto-suave);
            text-align: center;
            padding: 30px 0;
            font-style: italic;
        }
        
        .text-success { color: var(--success); }
        .text-danger { color: var(--danger); }
        .text-muted { color: var(--texto-suave); }
        .fw-bold { font-weight: 700; }
        .mt-3 { margin-top: 15px; }
        .mb-3 { margin-bottom: 15px; }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>📊 Resumo de Produção</h1>
            <span class="filter-badge">📅 <?php echo $filterLabel; ?></span>
        </div>
        
        <form method="post" class="filter-form" id="filterForm">
            <div class="row">
                <div class="form-group">
                    <label for="filter_type">Período</label>
                    <select name="filter_type" id="filter_type" onchange="toggleDateRange()">
                        <option value="today" <?php echo $filterType == 'today' ? 'selected' : ''; ?>>Hoje</option>
                        <option value="yesterday" <?php echo $filterType == 'yesterday' ? 'selected' : ''; ?>>Ontem</option>
                        <option value="this_week" <?php echo $filterType == 'this_week' ? 'selected' : ''; ?>>Esta semana</option>
                        <option value="this_month" <?php echo $filterType == 'this_month' ? 'selected' : ''; ?>>Este mês</option>
                        <option value="last_month" <?php echo $filterType == 'last_month' ? 'selected' : ''; ?>>Mês anterior</option>
                        <option value="this_year" <?php echo $filterType == 'this_year' ? 'selected' : ''; ?>>Este ano</option>
                        <option value="total" <?php echo $filterType == 'total' ? 'selected' : ''; ?>>Total geral</option>
                        <option value="custom" <?php echo $filterType == 'custom' ? 'selected' : ''; ?>>Personalizado</option>
                    </select>
                </div>
                
                <div class="form-group" id="dateRangeGroup" style="<?php echo $filterType == 'custom' ? '' : 'display:none;'; ?>">
                    <label>Intervalo</label>
                    <div class="date-range">
                        <input type="date" name="start_date" value="<?php echo isset($_POST['start_date']) ? $_POST['start_date'] : date('Y-m-d'); ?>">
                        <span>até</span>
                        <input type="date" name="end_date" value="<?php echo isset($_POST['end_date']) ? $_POST['end_date'] : date('Y-m-d'); ?>">
                    </div>
                </div>
                
                <div class="form-group" style="flex: 0 0 auto;">
                    <button type="submit" class="btn-primary">🔍 Consultar</button>
                </div>
            </div>
        </form>
        
        <?php if ($hasData): ?>
        
        <!-- STATS CARDS -->
<!-- STATS CARDS -->

<?php
// Obter as fábricas pela mesma ordem em que existem em $siteData
$fabricas = array_values($siteData);

// Garantir que temos sempre duas posições
$fabrica1 = isset($fabricas[0]) ? $fabricas[0] : [
    'malotes' => 0,
    'cubico' => 0,
    'qualidade_1' => 0,
    'qualidade_2' => 0
];

$fabrica2 = isset($fabricas[1]) ? $fabricas[1] : [
    'malotes' => 0,
    'cubico' => 0,
    'qualidade_1' => 0,
    'qualidade_2' => 0
];

// Nomes reais das fábricas vindos da BD
$nomesFabricas = array_keys($siteData);

$nomeFabrica1 = isset($nomesFabricas[0]) ? $nomesFabricas[0] : 'Fábrica 1';
$nomeFabrica2 = isset($nomesFabricas[1]) ? $nomesFabricas[1] : 'Fábrica 2';
?>

<div class="stats-grid">

    <!-- ==========================================
         CARD 1 - MALOТES
         ========================================== -->
    <div class="stat-card total">

        <div class="stat-label">📦 MALOТES</div>

        <div style="
            display:flex;
            justify-content:space-between;
            align-items:center;
            margin-top:12px;
        ">
            <span style="font-size:13px; color:#888;">
                <?php echo htmlspecialchars($nomeFabrica1); ?>
            </span>

            <strong style="font-size:20px; color:var(--primary);">
                <?php echo number_format($fabrica1['malotes'], 0, ',', '.'); ?>
            </strong>
        </div>

        <div style="
            display:flex;
            justify-content:space-between;
            align-items:center;
            margin-top:10px;
        ">
            <span style="font-size:13px; color:#888;">
                <?php echo htmlspecialchars($nomeFabrica2); ?>
            </span>

            <strong style="font-size:20px; color:var(--primary);">
                <?php echo number_format($fabrica2['malotes'], 0, ',', '.'); ?>
            </strong>
        </div>

        <div style="
            border-top:2px solid #f0f0f0;
            margin-top:15px;
            padding-top:10px;
        ">
            <div style="
                display:flex;
                justify-content:space-between;
                align-items:center;
            ">
                <span style="
                    font-size:13px;
                    font-weight:700;
                    color:#666;
                ">
                    Total Malotes
                </span>

                <strong style="
                    font-size:24px;
                    color:var(--primary);
                ">
                    <?php echo number_format($stats->getTotalMalotes(), 0, ',', '.'); ?>
                </strong>
            </div>
        </div>

    </div>


    <!-- ==========================================
         CARD 2 - FÁBRICA 1
         ========================================== -->
    <div class="stat-card quality-1">

        <div class="stat-label">
            🏭 <?php echo htmlspecialchars($nomeFabrica1); ?>
        </div>

        <div style="
            display:flex;
            justify-content:space-between;
            align-items:center;
            margin-top:12px;
        ">
            <span style="font-size:13px; color:#888;">
                Total m³ 1ª
            </span>

            <strong style="
                font-size:20px;
                color:var(--success);
            ">
                <?php echo number_format($fabrica1['qualidade_1'], 2, ',', '.'); ?> m³
            </strong>
        </div>

        <div style="
            display:flex;
            justify-content:space-between;
            align-items:center;
            margin-top:10px;
        ">
            <span style="font-size:13px; color:#888;">
                Total m³ 2ª
            </span>

            <strong style="
                font-size:20px;
                color:var(--danger);
            ">
                <?php echo number_format($fabrica1['qualidade_2'], 2, ',', '.'); ?> m³
            </strong>
        </div>

        <div style="
            border-top:2px solid #f0f0f0;
            margin-top:15px;
            padding-top:10px;
        ">
            <div style="
                display:flex;
                justify-content:space-between;
                align-items:center;
            ">
                <span style="
                    font-size:13px;
                    font-weight:700;
                    color:#666;
                ">
                    Total m³
                </span>

                <strong style="
                    font-size:24px;
                    color:var(--primary);
                ">
                    <?php echo number_format($fabrica1['cubico'], 2, ',', '.'); ?> m³
                </strong>
            </div>
        </div>

    </div>


    <!-- ==========================================
         CARD 3 - FÁBRICA 2
         ========================================== -->
    <div class="stat-card quality-2">

        <div class="stat-label">
            🏭 <?php echo htmlspecialchars($nomeFabrica2); ?>
        </div>

        <div style="
            display:flex;
            justify-content:space-between;
            align-items:center;
            margin-top:12px;
        ">
            <span style="font-size:13px; color:#888;">
                Total m³ 1ª
            </span>

            <strong style="
                font-size:20px;
                color:var(--success);
            ">
                <?php echo number_format($fabrica2['qualidade_1'], 2, ',', '.'); ?> m³
            </strong>
        </div>

        <div style="
            display:flex;
            justify-content:space-between;
            align-items:center;
            margin-top:10px;
        ">
            <span style="font-size:13px; color:#888;">
                Total m³ 2ª
            </span>

            <strong style="
                font-size:20px;
                color:var(--danger);
            ">
                <?php echo number_format($fabrica2['qualidade_2'], 2, ',', '.'); ?> m³
            </strong>
        </div>

        <div style="
            border-top:2px solid #f0f0f0;
            margin-top:15px;
            padding-top:10px;
        ">
            <div style="
                display:flex;
                justify-content:space-between;
                align-items:center;
            ">
                <span style="
                    font-size:13px;
                    font-weight:700;
                    color:#666;
                ">
                    Total m³
                </span>

                <strong style="
                    font-size:24px;
                    color:var(--primary);
                ">
                    <?php echo number_format($fabrica2['cubico'], 2, ',', '.'); ?> m³
                </strong>
            </div>
        </div>

    </div>


    <?php if ($data['days_count'] > 1): ?>

    <!-- ==========================================
         CARD - MÉDIA DIÁRIA
         ========================================== -->
    <?php if ($data['days_count'] > 1): ?>
<div class="stat-card warning">
    <div class="stat-label">📈 Média Diária</div>

    <div style="margin-top: 10px;">
        <div style="font-weight: 600; font-size: 0.9rem;">
            <?php echo htmlspecialchars($nomeFabrica1); ?>
        </div>

        <div class="stat-value" style="font-size: 1.6rem;">
            <?php echo number_format(
                $stats->getDailyAvgBySite($nomesFabricas[0]),
                2,
                ',',
                '.'
            ); ?> m³
        </div>
    </div>

    <div style="margin-top: 12px; padding-top: 10px; border-top: 1px solid #ddd;">
        <div style="font-weight: 600; font-size: 0.9rem;">
            <?php echo htmlspecialchars($nomeFabrica2); ?>
        </div>

        <div class="stat-value" style="font-size: 1.6rem;">
            <?php echo number_format(
                $stats->getDailyAvgBySite($nomesFabricas[1]),
                2,
                ',',
                '.'
            ); ?> m³
        </div>
    </div>

    <div class="stat-sub" style="margin-top: 10px;">
        <?php echo $data['days_count']; ?> dias de produção
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
</div>
        
        <!-- TABELA POR MEDIDA -->
        <div class="section">
            <div class="section-title">
                <span>📏 Totais por Medida</span>
                <span class="badge"><?php echo count($data['by_measure']); ?> medidas</span>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Medida</th>
                            <th>Malotes</th>
                            <th>Volume (m³)</th>
                            <th>% do Total</th>
                            <th>Média m³/malote</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php 
                    $sorted_measures = $data['by_measure'];
                    uasort($sorted_measures, function($a, $b) {
                        return $b['cubico'] <=> $a['cubico'];
                    });
                    foreach ($sorted_measures as $medida => $values): 
                        $percent = $totalCubico > 0 ? ($values['cubico'] / $totalCubico * 100) : 0;
                        $avg = $values['malotes'] > 0 ? ($values['cubico'] / $values['malotes']) : 0;
                    ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($medida); ?></strong></td>
                            <td><?php echo number_format($values['malotes'], 0, ',', '.'); ?></td>
                            <td><?php echo number_format($values['cubico'], 3, ',', '.'); ?></td>
                            <td><?php echo number_format($percent, 1); ?>%</td>
                            <td><?php echo number_format($avg, 3, ',', '.'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="total-row">
                            <td>TOTAL</td>
                            <td><?php echo number_format($stats->getTotalMalotes(), 0, ',', '.'); ?></td>
                            <td><?php echo number_format($stats->getTotalCubico(), 3, ',', '.'); ?></td>
                            <td>100%</td>
                            <td><?php echo number_format($stats->getAvgCubicoPerMalote(), 3, ',', '.'); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        
                <!-- GRÁFICOS -->
        <div class="section">
            <div class="section-title">
                <span>📊 Gráficos de Distribuição</span>
            </div>
            
            <div class="chart-grid">
                <!-- Gráfico Qualidade -->
                <div class="chart-card">
                    <h4>🎯 Distribuição por Qualidade</h4>
                    <div class="chart-wrapper">
                        <canvas id="qualidadeChart"></canvas>
                    </div>
                </div>
                
                <!-- Gráfico Fábricas -->
                <?php if ($hasSites): ?>
                <div class="chart-card">
                    <h4>🏭 Distribuição por Fábrica</h4>
                    <div class="chart-wrapper">
                        <canvas id="fabricasChart"></canvas>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Gráfico Linhas -->
                <?php if ($hasLines): ?>
                <div class="chart-card">
                    <h4>🔧 Distribuição por Linha de Produção</h4>
                    <div class="chart-wrapper">
                        <canvas id="linhasChart"></canvas>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- TABELA POR QUALIDADE -->
        <div class="section">
            <div class="section-title">
                <span>🏷️ Totais por Qualidade</span>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Qualidade</th>
                            <th>Malotes</th>
                            <th>Volume (m³)</th>
                            <th>% do Total</th>
                            <th>Média m³/malote</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($qualities as $qualidade => $values): 
                        $label = $qualidade == 1 ? '1ª Qualidade' : '2ª Qualidade';
                        $class = $qualidade == 1 ? 'quality-1' : 'quality-2';
                        $percent = $totalCubico > 0 ? ($values['cubico'] / $totalCubico * 100) : 0;
                        $avg = $values['malotes'] > 0 ? ($values['cubico'] / $values['malotes']) : 0;
                    ?>
                        <tr class="<?php echo $class; ?>">
                            <td><strong><?php echo $label; ?></strong></td>
                            <td><?php echo number_format($values['malotes'], 0, ',', '.'); ?></td>
                            <td><?php echo number_format($values['cubico'], 3, ',', '.'); ?></td>
                            <td><?php echo number_format($percent, 1); ?>%</td>
                            <td><?php echo number_format($avg, 3, ',', '.'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- TABELA POR FÁBRICA -->
        <?php if ($hasSites): ?>
        <div class="section">
            <div class="section-title">
                <span>🏭 Totais por Fábrica</span>
                <span class="badge"><?php echo count($siteData); ?> fábricas</span>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Fábrica</th>
                            <th>Malotes</th>
                            <th>Volume (m³)</th>
                            <th>% do Total</th>
                            <th>1ª Qualidade</th>
                            <th>2ª Qualidade</th>
                            <th>% 1ª Qual.</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php 
                    $sorted_sites = $siteData;
                    uasort($sorted_sites, function($a, $b) {
                        return $b['cubico'] <=> $a['cubico'];
                    });
                    foreach ($sorted_sites as $nome => $values): 
                        $percent = $totalCubico > 0 ? ($values['cubico'] / $totalCubico * 100) : 0;
                        $qual1_percent = $values['cubico'] > 0 ? ($values['qualidade_1'] / $values['cubico'] * 100) : 0;
                    ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($nome); ?></strong></td>
                            <td><?php echo number_format($values['malotes'], 0, ',', '.'); ?></td>
                            <td><?php echo number_format($values['cubico'], 3, ',', '.'); ?></td>
                            <td><?php echo number_format($percent, 1); ?>%</td>
                            <td class="text-success"><?php echo number_format($values['qualidade_1'], 3, ',', '.'); ?></td>
                            <td class="text-danger"><?php echo number_format($values['qualidade_2'], 3, ',', '.'); ?></td>
                            <td><?php echo number_format($qual1_percent, 1); ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- TABELA POR LINHA -->
        <?php if ($hasLines): ?>
        <div class="section">
            <div class="section-title">
                <span>🔧 Totais por Linha de Produção</span>
                <span class="badge"><?php echo count($lineData); ?> linhas</span>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Linha</th>
                            <th>Malotes</th>
                            <th>Volume (m³)</th>
                            <th>% do Total</th>
                            <th>Média m³/malote</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php 
                    $sorted_lines = $lineData;
                    uasort($sorted_lines, function($a, $b) {
                        return $b['cubico'] <=> $a['cubico'];
                    });
                    foreach ($sorted_lines as $nome => $values): 
                        $percent = $totalCubico > 0 ? ($values['cubico'] / $totalCubico * 100) : 0;
                        $avg = $values['malotes'] > 0 ? ($values['cubico'] / $values['malotes']) : 0;
                    ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($nome); ?></strong></td>
                            <td><?php echo number_format($values['malotes'], 0, ',', '.'); ?></td>
                            <td><?php echo number_format($values['cubico'], 3, ',', '.'); ?></td>
                            <td><?php echo number_format($percent, 1); ?>%</td>
                            <td><?php echo number_format($avg, 3, ',', '.'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- ============================================ -->
        <!-- TOP 10 - CORRIGIDO -->
        <!-- ============================================ -->
        <div class="section">
            <div class="section-title">
                <span>🏆 Top 10 do Período Selecionado</span>
                <span class="badge badge-info"><?php echo $filterLabel; ?></span>
            </div>
            
            <div class="top-list">
                <!-- Top 10 Medidas -->
                <div>
                    <div class="top-header">
                        <h5>📏 Medidas mais produzidas</h5>
                        <span class="top-total">Total: <?php echo number_format($totalCubico, 2, ',', '.'); ?> m³</span>
                    </div>
                    <?php 
                    $rank = 1;
                    foreach ($topMeasures as $medida => $values): 
                        $percent = $totalCubico > 0 ? ($values['cubico'] / $totalCubico * 100) : 0;
                        $color = $rank <= 3 ? '#ffc107' : '#3498db';
                    ?>
                    <div class="top-item" style="border-left-color: <?php echo $color; ?>;">
                        <span>
                            <span class="rank">#<?php echo $rank; ?></span>
                            <span class="name"><?php echo htmlspecialchars($medida); ?></span>
                        </span>
                        <span>
                            <span class="value"><?php echo number_format($values['cubico'], 2, ',', '.'); ?> m³</span>
                            <span class="percentage">(<?php echo number_format($percent, 1); ?>%)</span>
                        </span>
                    </div>
                    <?php 
                    $rank++;
                    endforeach; 
                    
                    if (count($topMeasures) == 0):
                    ?>
                    <p class="text-muted">Nenhuma medida encontrada no período.</p>
                    <?php endif; ?>
                </div>
                
                <!-- Top 10 Travamentos - CORRIGIDO -->
                <div>
                    <div class="top-header">
                        <h5>🔩 Travamentos mais usados</h5>
                        <span class="top-total">Total: <?php echo number_format($totalTravamentosCubico, 2, ',', '.'); ?> m³</span>
                    </div>
                    <?php 
                    if (count($topTravamentos) > 0):
                        $rank = 1;
                        foreach ($topTravamentos as $travamento => $values): 
                            // Calcular porcentagem em relação ao total de travamentos
                            $percent = $totalTravamentosCubico > 0 ? ($values['cubico_travamentos'] / $totalTravamentosCubico * 100) : 0;
                            $color = $rank <= 3 ? '#ffc107' : '#3498db';
                    ?>
                    <div class="top-item" style="border-left-color: <?php echo $color; ?>;">
                        <span>
                            <span class="rank">#<?php echo $rank; ?></span>
                            <span class="name"><?php echo htmlspecialchars($travamento); ?></span>
                        </span>
                        <span>
                            <span class="value"><?php echo number_format($values['cubico_travamentos'], 2, ',', '.'); ?> m³</span>
                            <span class="percentage">(<?php echo number_format($percent, 1); ?>%)</span>
                        </span>
                    </div>
                    <?php 
                        $rank++;
                        endforeach; 
                    else: 
                    ?>
                    <p class="text-muted">Nenhum travamento registrado no período.</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Resumo do período -->
            <div style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #eee; display: flex; gap: 30px; flex-wrap: wrap; justify-content: center;">
                <div style="text-align: center;">
                    <span style="font-size: 13px; color: #888;">📦 Total de Malotes</span>
                    <div style="font-size: 20px; font-weight: 700; color: var(--primary);"><?php echo number_format($stats->getTotalMalotes(), 0, ',', '.'); ?></div>
                </div>
                <div style="text-align: center;">
                    <span style="font-size: 13px; color: #888;">📐 Cúbico Total</span>
                    <div style="font-size: 20px; font-weight: 700; color: var(--primary);"><?php echo number_format($stats->getTotalCubico(), 2, ',', '.'); ?> m³</div>
                </div>
                <div style="text-align: center;">
                    <span style="font-size: 13px; color: #888;">📏 Peças</span>
                    <div style="font-size: 20px; font-weight: 700; color: var(--success);"><?php echo number_format($stats->getCubicoPecasTotal(), 2, ',', '.'); ?> m³</div>
                </div>
                <div style="text-align: center;">
                    <span style="font-size: 13px; color: #888;">🔩 Travamentos</span>
                    <div style="font-size: 20px; font-weight: 700; color: var(--info);"><?php echo number_format($stats->getCubicoTravamentosTotal(), 2, ',', '.'); ?> m³</div>
                </div>
                <div style="text-align: center;">
                    <span style="font-size: 13px; color: #888;">📊 Média por Malote</span>
                    <div style="font-size: 20px; font-weight: 700; color: var(--warning);"><?php echo number_format($stats->getAvgCubicoPerMalote(), 3, ',', '.'); ?> m³</div>
                </div>
            </div>
        </div>
        
        <!-- EVOLUÇÃO -->
        <?php if ($showDaily || $showMonthly): ?>
        <div class="section">
            <div class="section-title">
                <span>📈 Evolução da Produção</span>
            </div>
            
            <?php if ($showDaily): ?>
            <div class="chart-card" style="border: none; padding: 0; margin-bottom: 20px;">
                <h4>Evolução Diária (m³)</h4>
                <div style="position: relative; height: 300px; width: 100%;">
                    <canvas id="dailyEvolutionChart"></canvas>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if ($showMonthly): ?>
            <div class="chart-card" style="border: none; padding: 0;">
                <h4>Evolução Mensal (m³)</h4>
                <div style="position: relative; height: 300px; width: 100%;">
                    <canvas id="monthlyEvolutionChart"></canvas>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
        <?php else: ?>
        <div class="section">
            <p class="no-data">📭 Nenhum dado encontrado para o período selecionado.</p>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- SCRIPTS DOS GRÁFICOS -->
    <script>
    function toggleDateRange() {
        const filterType = document.getElementById('filter_type');
        const dateRange = document.getElementById('dateRangeGroup');
        dateRange.style.display = filterType.value === 'custom' ? 'flex' : 'none';
    }
    
    document.addEventListener('DOMContentLoaded', function() {
        <?php if ($hasData): ?>
        
        // Cores
        const coresQualidade = ['#28a745', '#dc3545'];
        const coresFabricas = ['#007bff', '#6610f2', '#6f42c1', '#e83e8c', '#fd7e14', '#20c997', '#17a2b8', '#6c757d', '#343a40', '#ffc107'];
        const coresLinhas = ['#ffc107', '#343a40', '#28a745', '#17a2b8', '#6f42c1', '#fd7e14', '#007bff', '#e83e8c', '#20c997', '#6610f2'];
        
        // ========================================
        // GRÁFICO DE QUALIDADE
        // ========================================
        const ctxQualidade = document.getElementById('qualidadeChart');
        if (ctxQualidade) {
            new Chart(ctxQualidade, {
                type: 'pie',
                data: {
                    labels: ['1ª Qualidade', '2ª Qualidade'],
                    datasets: [{
                        data: [<?php echo $qualidade1; ?>, <?php echo $qualidade2; ?>],
                        backgroundColor: coresQualidade,
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom' },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                    const percent = total > 0 ? (context.raw / total * 100).toFixed(1) : 0;
                                    return context.label + ': ' + context.raw.toFixed(3) + ' m³ (' + percent + '%)';
                                }
                            }
                        }
                    }
                }
            });
        }
        
        // ========================================
        // GRÁFICO DE FÁBRICAS
        // ========================================
        <?php if ($hasSites): ?>
        const ctxFabricas = document.getElementById('fabricasChart');
        if (ctxFabricas) {
            const labelsFabricas = <?php echo json_encode($siteLabels); ?>;
            const dataFabricas = <?php echo json_encode($siteValues); ?>;
            
            new Chart(ctxFabricas, {
                type: 'pie',
                data: {
                    labels: labelsFabricas,
                    datasets: [{
                        data: dataFabricas,
                        backgroundColor: coresFabricas.slice(0, dataFabricas.length),
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom' },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                    const percent = total > 0 ? (context.raw / total * 100).toFixed(1) : 0;
                                    return context.label + ': ' + context.raw.toFixed(3) + ' m³ (' + percent + '%)';
                                }
                            }
                        }
                    }
                }
            });
        }
        <?php endif; ?>

        // ========================================
        // GRÁFICO DE LINHAS
        // ========================================
        <?php if ($hasLines): ?>
        const ctxLinhas = document.getElementById('linhasChart');
        if (ctxLinhas) {
            const labelsLinhas = <?php echo json_encode($lineLabels); ?>;
            const dataLinhas = <?php echo json_encode($lineValues); ?>;
            
            new Chart(ctxLinhas, {
                type: 'pie',
                data: {
                    labels: labelsLinhas,
                    datasets: [{
                        data: dataLinhas,
                        backgroundColor: coresLinhas.slice(0, dataLinhas.length),
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom' },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                    const percent = total > 0 ? (context.raw / total * 100).toFixed(1) : 0;
                                    return context.label + ': ' + context.raw.toFixed(3) + ' m³ (' + percent + '%)';
                                }
                            }
                        }
                    }
                }
            });
        }
        <?php endif; ?>
        
        // ========================================
        // GRÁFICO DE EVOLUÇÃO DIÁRIA
        // ========================================
        <?php if ($showDaily): ?>
        const ctxDaily = document.getElementById('dailyEvolutionChart');
        if (ctxDaily) {
            const dailyLabels = <?php echo json_encode($dailyLabelsFormatted); ?>;
            const dailyValues = <?php echo json_encode($dailyValues); ?>;
            
            new Chart(ctxDaily, {
                type: 'bar',
                data: {
                    labels: dailyLabels,
                    datasets: [{
                        label: 'Volume (m³)',
                        data: dailyValues,
                        backgroundColor: 'rgba(52, 152, 219, 0.6)',
                        borderColor: 'rgba(52, 152, 219, 1)',
                        borderWidth: 2,
                        borderRadius: 4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    if (context.raw === undefined || context.raw === null) {
                                        return '0.000 m³';
                                    }
                                    return context.raw.toFixed(3) + ' m³';
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            ticks: {
                                maxRotation: 45,
                                minRotation: 0,
                                autoSkip: true,
                                maxTicksLimit: 20
                            }
                        },
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return value.toFixed(2) + ' m³';
                                }
                            }
                        }
                    }
                }
            });
        }
        <?php endif; ?>
        
        // ========================================
        // GRÁFICO DE EVOLUÇÃO MENSAL
        // ========================================
        <?php if ($showMonthly): ?>
        const ctxMonthly = document.getElementById('monthlyEvolutionChart');
        if (ctxMonthly) {
            const monthLabels = <?php echo json_encode($monthLabelsFormatted); ?>;
            const monthValues = <?php echo json_encode($monthValues); ?>;
            
            new Chart(ctxMonthly, {
                type: 'line',
                data: {
                    labels: monthLabels,
                    datasets: [{
                        label: 'Volume (m³)',
                        data: monthValues,
                        backgroundColor: 'rgba(40, 167, 69, 0.2)',
                        borderColor: 'rgba(40, 167, 69, 1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.3,
                        pointRadius: 5,
                        pointBackgroundColor: 'rgba(40, 167, 69, 1)'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    if (context.raw === undefined || context.raw === null) {
                                        return '0.000 m³';
                                    }
                                    return context.raw.toFixed(3) + ' m³';
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            ticks: {
                                maxRotation: 45,
                                minRotation: 0
                            }
                        },
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return value.toFixed(2) + ' m³';
                                }
                            }
                        }
                    }
                }
            });
        }
        <?php endif; ?>
        
        <?php endif; ?>
    });
    </script>
    
</body>
</html>
<?php $link->close(); ?>