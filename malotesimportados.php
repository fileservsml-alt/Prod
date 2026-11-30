<?php
require_once "config.php"; // Arquivo com a conexão ao banco de dados
checkAuth();

// Verifica se uma data foi submetida
$data_selecionada = isset($_POST['data_consulta']) ? $_POST['data_consulta'] : date('Y-m-d');

?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <title>Totais de Malotes por Medida</title>
    <style>
        h1, h2, h3 {
            color: var(--texto);
        }
        form {
            background: #f9f9f9;
            padding: 20px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            margin-bottom: 10px; /* Reduzi a margem inferior */
        }
        th, td {
            border: 1px solid var(--borda);
            padding: 3px;
            text-align: left;
        }
        th {
            background-color: #3498db;
            color: white;
        }
        tr:nth-child(even) {
            background-color: var(--superficie-2);
        }
        .total-row {
            font-weight: bold;
            background-color: #e1e1e1 !important;
        }
        .quality-1 {
            background-color: #d4edda !important;
        }
        .quality-2 {
            background-color: #f8d7da !important;
        }
        button {
            background-color: #3498db;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            padding: 8px 15px;
        }
        button:hover {
            background-color: #2980b9;
        }
        .no-data {
            color: #e74c3c;
            font-style: italic;
        }
        .summary-section {
            margin-top: 30px; /* Reduzi o espaçamento */
            border-top: 2px solid #3498db;
            padding-top: 15px; /* Reduzi o padding */
        }
        .container {
            padding: 20px;
        }
        .chart-container {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-around;
            margin: 20px 0; /* Reduzi a margem */
        }
        .chart-wrapper {
            width: 45%;
            min-width: 300px;
            margin: 10px;
            padding: 15px;
            background: var(--superficie);
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .chart-title {
            text-align: center;
            margin-bottom: 10px;
            font-weight: bold;
            color: var(--texto);
        }
        /* Adicionei esta classe para a primeira tabela */
        .first-table {
            margin-bottom: 30px; /* Ajuste para igualar às outras */
        }
    </style>
    <!-- Adicionando Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <?php include "menu.php"; ?>
    <div class="container">
        <h1>Resumo de Produção Diária</h1>
        
        <form method="post">
            <label for="data_consulta">Selecione a data:</label>
            <input type="date" id="data_consulta" name="data_consulta" 
                   value="<?php echo $data_selecionada; ?>" max="<?php echo date('Y-m-d'); ?>">
            <button type="submit">Consultar</button>
        </form>

        <?php
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            echo "<h2>Resultados para " . date('d/m/Y', strtotime($data_selecionada)) . "</h2>";
            
            // Arrays para armazenar dados dos gráficos
            $grafico_qualidade_labels = ['1ª Qualidade', '2ª Qualidade'];
            $grafico_qualidade_data = [0, 0];
            $grafico_fabricas_labels = [];
            $grafico_fabricas_data = [];
            $grafico_linhas_labels = [];
            $grafico_linhas_data = [];
            
            // Consulta para totais por medida e qualidade
            $sql = "SELECT 
                        Partsize as medida,
                        Part_qual as qualidade,
                        COUNT(*) as total_malotes,
                        SUM(
                            (IFNULL(Part_length, 0) * IFNULL(Part_width, 0) * IFNULL(Part_thick, 0) * IFNULL(Part_num, 0)) +
                            (IFNULL(Trav_length, 0) * IFNULL(Trav_width, 0) * IFNULL(Trav_thick, 0) * IFNULL(Trav_num, 0))
                        ) AS CubicoTotal
                    FROM tblmalotes
                    WHERE DATE(created_at) = ? AND Estado != 0
                    GROUP BY Partsize, Part_qual
                    ORDER BY Part_length, Part_width, Part_thick, Part_qual, Part_num";
            
            $stmt = $link->prepare($sql);
            $stmt->bind_param("s", $data_selecionada);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                echo "<div class='first-table w-50'>";
                echo "<h3>Detalhe por Medida e Qualidade</h3>";
                echo "<table>";
                echo "<tr>
                        <th>Medida</th>
                        <th>Total Malotes</th>
                        <th>Cúbico Total (m³)</th>
                      </tr>";
                
                $total_geral_malotes = 0;
                $total_geral_cubico_1 = 0;
                $total_geral_cubico_2 = 0;
                
                while ($row = $result->fetch_assoc()) {
                    $quality_class = $row['qualidade'] == 1 ? 'quality-1' : 'quality-2';
                    echo "<tr class='$quality_class'>";
                    echo "<td>" . htmlspecialchars($row['medida']) . "</td>";
                    echo "<td>" . $row['total_malotes'] . "</td>";
                    echo "<td>" . number_format($row['CubicoTotal']/1000000000, 3) . "</td>";
                    echo "</tr>";
                    
                    $total_geral_malotes += $row['total_malotes'];
                    
                    if ($row['qualidade'] == 1) {
                        $total_geral_cubico_1 += $row['CubicoTotal'];
                    } else {
                        $total_geral_cubico_2 += $row['CubicoTotal'];
                    }
                }
                
                // Atualiza dados do gráfico de qualidade
                $grafico_qualidade_data = [
                    $total_geral_cubico_1/1000000000, 
                    $total_geral_cubico_2/1000000000
                ];
                
                // Linha de totais gerais
                echo "<tr class='total-row'>";
                echo "<td>TOTAL</td>";
                echo "<td>" . $total_geral_malotes . "</td>";
                echo "<td>" . number_format(($total_geral_cubico_1 + $total_geral_cubico_2)/1000000000, 3) . "</td>";
                echo "</tr>";
                
                echo "</table>";
                echo "</div>";
                
                // =============================================
                // Seção de Gráficos
                // =============================================
                echo '<div class="chart-container w-50">';
                
                // Gráfico de Qualidade (agora dentro de chart-wrapper como os outros)
                echo '<div class="chart-wrapper">';
                echo '<div class="chart-title">Distribuição por Qualidade (m³)</div>';
                echo '<canvas id="qualidadeChart"></canvas>';
                echo '</div>';
                
                // =============================================
                // Resumo por Fábrica (Site)
                // =============================================
                echo "<div class='summary-section'>";
                echo "<h3>Resumo por Fábrica</h3>";
                
                $sql_sites = "SELECT 
                                m.site,
                                s.site as nome_fabrica,
                                m.Part_qual as qualidade,
                                COUNT(*) as total_malotes,
                                SUM(
                                    (IFNULL(m.Part_length, 0) * IFNULL(m.Part_width, 0) * IFNULL(m.Part_thick, 0) * IFNULL(m.Part_num, 0)) +
                                    (IFNULL(m.Trav_length, 0) * IFNULL(m.Trav_width, 0) * IFNULL(m.Trav_thick, 0) * IFNULL(m.Trav_num, 0))
                                ) as CubicoTotal
                              FROM tblmalotes m
                              JOIN tblsites s ON m.site = s.siteID
                              WHERE DATE(m.created_at) = ? AND m.Estado != 0
                              GROUP BY m.site, m.Part_qual
                              ORDER BY s.site, m.Part_qual";
                
                $stmt_sites = $link->prepare($sql_sites);
                $stmt_sites->bind_param("s", $data_selecionada);
                $stmt_sites->execute();
                $result_sites = $stmt_sites->get_result();
                
                if ($result_sites->num_rows > 0) {
                    echo "<table>";
                    echo "<tr>
                            <th>Fábrica</th>
                            <th>Qualidade</th>
                            <th>Total Malotes</th>
                            <th>Cúbico Total (m³)</th>
                          </tr>";
                    
                    $current_site = null;
                    $site_total_malotes = 0;
                    $site_total_cubico_1 = 0;
                    $site_total_cubico_2 = 0;
                    $fabrica_totais = [];
                    
                    while ($row = $result_sites->fetch_assoc()) {
                        if ($current_site !== $row['site']) {
                            // Mostra o total da fábrica anterior (se houver)
                            if ($current_site !== null) {
                                echo "<tr class='total-row'>";
                                echo "<td colspan='2'>TOTAL " . htmlspecialchars($current_site_name) . "</td>";
                                echo "<td>" . $site_total_malotes . "</td>";
                                echo "<td>" . number_format(($site_total_cubico_1 + $site_total_cubico_2)/1000000000, 3) . "</td>";
                                echo "</tr>";
                                
                                // Armazena dados para o gráfico
                                $fabrica_totais[$current_site_name] = ($site_total_cubico_1 + $site_total_cubico_2)/1000000000;
                            }
                            
                            // Reseta para a nova fábrica
                            $current_site = $row['site'];
                            $current_site_name = $row['nome_fabrica'];
                            $site_total_malotes = 0;
                            $site_total_cubico_1 = 0;
                            $site_total_cubico_2 = 0;
                        }
                        
                        $quality_class = $row['qualidade'] == 1 ? 'quality-1' : 'quality-2';
                        echo "<tr class='$quality_class'>";
                        echo "<td>" . htmlspecialchars($row['nome_fabrica']) . "</td>";
                        echo "<td>" . ($row['qualidade'] == 1 ? '1ª' : '2ª') . "</td>";
                        echo "<td>" . $row['total_malotes'] . "</td>";
                        echo "<td>" . number_format($row['CubicoTotal']/1000000000, 3) . "</td>";
                        echo "</tr>";
                        
                        $site_total_malotes += $row['total_malotes'];
                        
                        if ($row['qualidade'] == 1) {
                            $site_total_cubico_1 += $row['CubicoTotal'];
                        } else {
                            $site_total_cubico_2 += $row['CubicoTotal'];
                        }
                    }
                    
                    // Mostra o total da última fábrica
                    if ($current_site !== null) {
                        echo "<tr class='total-row'>";
                        echo "<td colspan='2'>TOTAL " . htmlspecialchars($current_site_name) . "</td>";
                        echo "<td>" . $site_total_malotes . "</td>";
                        echo "<td>" . number_format(($site_total_cubico_1 + $site_total_cubico_2)/1000000000, 3) . "</td>";
                        echo "</tr>";
                        
                        // Armazena dados para o gráfico
                        $fabrica_totais[$current_site_name] = ($site_total_cubico_1 + $site_total_cubico_2)/1000000000;
                    }
                    
                    echo "</table>";
                    
                    // Prepara dados para o gráfico de fábricas
                    $grafico_fabricas_labels = array_keys($fabrica_totais);
                    $grafico_fabricas_data = array_values($fabrica_totais);
                    
                    // Gráfico de Fábricas
                    echo '<div class="chart-wrapper">';
                    echo '<div class="chart-title">Distribuição por Fábrica (m³)</div>';
                    echo '<canvas id="fabricasChart"></canvas>';
                    echo '</div>';
                    
                } else {
                    echo "<p class='no-data'>Nenhum dado encontrado por fábrica.</p>";
                }
                $stmt_sites->close();
                echo "</div>";
                
                // =============================================
                // Resumo por Linha de Produção
                // =============================================
                echo "<div class='summary-section'>";
                echo "<h3>Resumo por Linha de Produção</h3>";
                
                $sql_linhas = "SELECT 
                                l.linha as nome_linha,
                                m.Part_qual as qualidade,
                                COUNT(*) as total_malotes,
                                SUM(
                                    (IFNULL(m.Part_length, 0) * IFNULL(m.Part_width, 0) * IFNULL(m.Part_thick, 0) * IFNULL(m.Part_num, 0)) +
                                    (IFNULL(m.Trav_length, 0) * IFNULL(m.Trav_width, 0) * IFNULL(m.Trav_thick, 0) * IFNULL(m.Trav_num, 0))
                                ) as CubicoTotal
                               FROM tblmalotes m
                               JOIN tbllinha l ON m.Linha = l.linhaID
                               WHERE DATE(m.created_at) = ? AND m.Estado != 0
                               GROUP BY l.linha, m.Part_qual
                               ORDER BY l.linha, m.Part_qual";
                
                $stmt_linhas = $link->prepare($sql_linhas);
                $stmt_linhas->bind_param("s", $data_selecionada);
                $stmt_linhas->execute();
                $result_linhas = $stmt_linhas->get_result();
                
                if ($result_linhas->num_rows > 0) {
                    echo "<table>";
                    echo "<tr>
                            <th>Linha</th>
                            <th>Qualidade</th>
                            <th>Total Malotes</th>
                            <th>Cúbico Total (m³)</th>
                          </tr>";
                    
                    $current_linha = null;
                    $linha_total_malotes = 0;
                    $linha_total_cubico_1 = 0;
                    $linha_total_cubico_2 = 0;
                    $linha_totais = [];
                    
                    while ($row = $result_linhas->fetch_assoc()) {
                        if ($current_linha !== $row['nome_linha']) {
                            // Mostra o total da linha anterior (se houver)
                            if ($current_linha !== null) {
                                echo "<tr class='total-row'>";
                                echo "<td colspan='2'>TOTAL " . htmlspecialchars($current_linha) . "</td>";
                                echo "<td>" . $linha_total_malotes . "</td>";
                                echo "<td>" . number_format(($linha_total_cubico_1 + $linha_total_cubico_2)/1000000000, 3) . "</td>";
                                echo "</tr>";
                                
                                // Armazena dados para o gráfico
                                $linha_totais[$current_linha] = ($linha_total_cubico_1 + $linha_total_cubico_2)/1000000000;
                            }
                            
                            // Reseta para a nova linha
                            $current_linha = $row['nome_linha'];
                            $linha_total_malotes = 0;
                            $linha_total_cubico_1 = 0;
                            $linha_total_cubico_2 = 0;
                        }
                        
                        $quality_class = $row['qualidade'] == 1 ? 'quality-1' : 'quality-2';
                        echo "<tr class='$quality_class'>";
                        echo "<td>" . htmlspecialchars($row['nome_linha']) . "</td>";
                        echo "<td>" . ($row['qualidade'] == 1 ? '1ª' : '2ª') . "</td>";
                        echo "<td>" . $row['total_malotes'] . "</td>";
                        echo "<td>" . number_format($row['CubicoTotal']/1000000000, 3) . "</td>";
                        echo "</tr>";
                        
                        $linha_total_malotes += $row['total_malotes'];
                        
                        if ($row['qualidade'] == 1) {
                            $linha_total_cubico_1 += $row['CubicoTotal'];
                        } else {
                            $linha_total_cubico_2 += $row['CubicoTotal'];
                        }
                    }
                    
                    // Mostra o total da última linha
                    if ($current_linha !== null) {
                        echo "<tr class='total-row'>";
                        echo "<td colspan='2'>TOTAL " . htmlspecialchars($current_linha) . "</td>";
                        echo "<td>" . $linha_total_malotes . "</td>";
                        echo "<td>" . number_format(($linha_total_cubico_1 + $linha_total_cubico_2)/1000000000, 3) . "</td>";
                        echo "</tr>";
                        
                        // Armazena dados para o gráfico
                        $linha_totais[$current_linha] = ($linha_total_cubico_1 + $linha_total_cubico_2)/1000000000;
                    }
                    
                    echo "</table>";
                    
                    // Prepara dados para o gráfico de linhas
                    $grafico_linhas_labels = array_keys($linha_totais);
                    $grafico_linhas_data = array_values($linha_totais);
                    
                    // Gráfico de Linhas de Produção
                    echo '<div class="chart-wrapper">';
                    echo '<div class="chart-title">Distribuição por Linha de Produção (m³)</div>';
                    echo '<canvas id="linhasChart"></canvas>';
                    echo '</div>';
                    
                } else {
                    echo "<p class='no-data'>Nenhum dado encontrado por linha de produção.</p>";
                }
                $stmt_linhas->close();
                echo "</div>";
                
                // Fecha a seção de gráficos
                echo '</div>'; // .chart-container
                
                // Script para renderizar os gráficos
                echo '<script>
                document.addEventListener("DOMContentLoaded", function() {
                    // Cores para os gráficos
                    const coresQualidade = ["#28a745", "#dc3545"];
                    const coresFabricas = ["#007bff", "#6610f2", "#6f42c1", "#e83e8c", "#fd7e14", "#20c997", "#17a2b8", "#6c757d"];
                    const coresLinhas = ["#ffc107", "#343a40", "#28a745", "#17a2b8", "#6f42c1", "#fd7e14"];
                    
                    // Gráfico de Qualidade
                    if (document.getElementById("qualidadeChart")) {
                        new Chart(document.getElementById("qualidadeChart"), {
                            type: "pie",
                            data: {
                                labels: ' . json_encode($grafico_qualidade_labels) . ',
                                datasets: [{
                                    data: ' . json_encode($grafico_qualidade_data) . ',
                                    backgroundColor: coresQualidade,
                                    borderWidth: 1
                                }]
                            },
                            options: {
                                responsive: true,
                                plugins: {
                                    legend: {
                                        position: "bottom",
                                    },
                                    tooltip: {
                                        callbacks: {
                                            label: function(context) {
                                                let label = context.label || "";
                                                if (label) {
                                                    label += ": ";
                                                }
                                                label += context.raw.toFixed(3) + " m³";
                                                return label;
                                            }
                                        }
                                    }
                                }
                            }
                        });
                    }
                    
                    // Gráfico de Fábricas
                    if (document.getElementById("fabricasChart") && ' . json_encode($grafico_fabricas_labels) . '.length > 0) {
                        new Chart(document.getElementById("fabricasChart"), {
                            type: "pie",
                            data: {
                                labels: ' . json_encode($grafico_fabricas_labels) . ',
                                datasets: [{
                                    data: ' . json_encode($grafico_fabricas_data) . ',
                                    backgroundColor: coresFabricas,
                                    borderWidth: 1
                                }]
                            },
                            options: {
                                responsive: true,
                                plugins: {
                                    legend: {
                                        position: "bottom",
                                    },
                                    tooltip: {
                                        callbacks: {
                                            label: function(context) {
                                                let label = context.label || "";
                                                if (label) {
                                                    label += ": ";
                                                }
                                                label += context.raw.toFixed(3) + " m³";
                                                return label;
                                            }
                                        }
                                    }
                                }
                            }
                        });
                    }
                    
                    // Gráfico de Linhas de Produção
                    if (document.getElementById("linhasChart") && ' . json_encode($grafico_linhas_labels) . '.length > 0) {
                        new Chart(document.getElementById("linhasChart"), {
                            type: "pie",
                            data: {
                                labels: ' . json_encode($grafico_linhas_labels) . ',
                                datasets: [{
                                    data: ' . json_encode($grafico_linhas_data) . ',
                                    backgroundColor: coresLinhas,
                                    borderWidth: 1
                                }]
                            },
                            options: {
                                responsive: true,
                                plugins: {
                                    legend: {
                                        position: "bottom",
                                    },
                                    tooltip: {
                                        callbacks: {
                                            label: function(context) {
                                                let label = context.label || "";
                                                if (label) {
                                                    label += ": ";
                                                }
                                                label += context.raw.toFixed(3) + " m³";
                                                return label;
                                            }
                                        }
                                    }
                                }
                            }
                        });
                    }
                });
                </script>';
                
            } else {
                echo "<p class='no-data'>Nenhum malote encontrado para esta data.</p>";
            }
            
            $stmt->close();
        }
        ?>
    </div>
</body>
</html>
<?php
$link->close();
?>