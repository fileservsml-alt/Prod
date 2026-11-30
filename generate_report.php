<?php
require_once "reports/tfpdf.php";
require_once "config.php";
checkAuth();

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["selected_rows"])) {
    $selected_rows = $_POST["selected_rows"];
    
    // Configurações de layout
    $rowHeight = 5;
    $headerHeight = 40; // Altura do cabeçalho (logo + título)
    $tableHeaderHeight = 5; // Altura do cabeçalho da tabela
    $footerHeight = 15; // Altura do rodapé
    $maxY = 200 - $footerHeight; // Altura útil da página (A5 height = 210mm)
    $startX = 20; // Margem esquerda para a tabela
    $total_cubic = 0;
    // PDF real
    $pdf = new tFPDF('P','mm','A5');
    $pdf->AddFont('DejaVu','','DejaVuSansCondensed.ttf',true);
    $pdf->AddFont('DejaVu','B','DejaVuSansCondensed-Bold.ttf',true);
    $pdf->AddFont('DejaVu','I','DejaVuSansCondensed-Oblique.ttf',true);
    
    // Processar dados
    $grouped_data = [];
    foreach ($selected_rows as $row_data) {
        $row = json_decode(base64_decode($row_data), true);
        $count = isset($row['num_rows']) ? $row['num_rows'] : 1;
        
        // Calcula o volume total para este grupo
        $cubic = isset($row['cubic_m']) ? $row['cubic_m'] * $count : 0;
        $total_cubic += $cubic;
        
        $key = $row['Partsize'] . '|' . ($row['Travsize'] ?? '') . '|' . $row['Part_qual'];
        if (!isset($grouped_data[$key])) {
            $grouped_data[$key] = [
                'qty' => 0,
                'partsize' => $row['Partsize'],
                'travsize' => isset($row['Travsize']) && $row['Travsize'] > 0 ? $row['Travsize'] : '',
                'cubic' => 0, // Inicializa o volume do grupo
            ];
        }
        $grouped_data[$key]['qty'] += $count;
        $grouped_data[$key]['cubic'] += $cubic;
    }

    // Função para adicionar cabeçalho completo
    function addFullHeader($pdf) {
        $pdf->Image('img/SLamelasLogo.png',10,10,100);
        $pdf->Ln(15);
        
        $pdf->SetFont('DejaVu', 'B', 12);
        $pdf->Cell(0, 10, 'Relatório de Madeira', 0, 1, 'C');
        $pdf->Ln(5);
        
        // Cabeçalho da tabela
        $pdf->SetX(15);
        $pdf->SetFont('DejaVu', 'B', 10);
        $pdf->Cell(15, 5, 'Qtd.', 1, 0, 'C');
        $pdf->Cell(40, 5, 'Madeira', 1, 0, 'C');
        $pdf->Cell(40, 5, 'Travamentos', 1, 0, 'C');
        $pdf->Cell(30, 5, 'Volume (m³)', 1, 1, 'C');
        
        return $pdf->GetY(); // Retorna a posição Y após o cabeçalho
    }

    // Função para adicionar rodapé
    function addFooter($pdf, $current_page, $total_pages) {
        $pdf->SetY(180); // 15mm do final da página
        $pdf->SetFont('DejaVu', 'I', 8);
        $pdf->SetX(20);
        $pdf->Cell(90, 5, 'Relatório gerado em ' . date('d/m/Y H:i:s'), 0, 0, 'L');
        $pdf->Cell(0, 5, 'Página '.$current_page.' de '.$total_pages, 0, 0, 'R');
    }

    // Primeiro calculamos o total de páginas necessárias
    $tempY = $headerHeight + $tableHeaderHeight;
    $total_pages = 1;
    
    foreach ($grouped_data as $data) {
        if ($tempY + $rowHeight > $maxY) {
            $total_pages++;
            $tempY = $headerHeight + $tableHeaderHeight;
        }
        $tempY += $rowHeight;
    }
    
    // Verificar se a linha de totais cabe na última página
    if ($tempY + $rowHeight > $maxY) {
        $total_pages++; // Precisa de uma página extra para os totais
    }

    // Gerar o PDF real
    $current_page = 1;
    $pdf->AddPage();
    $currentY = addFullHeader($pdf);
    $total_malotes = 0;
    
    // Adicionar linhas da tabela
    foreach ($grouped_data as $data) {
        // Verificar se precisa de nova página ANTES de adicionar a linha
        if ($currentY + $rowHeight > $maxY) {
            addFooter($pdf, $current_page, $total_pages);
            $pdf->AddPage();
            $current_page++;
            $currentY = addFullHeader($pdf);
        }
        
        $pdf->SetX(15);
        $pdf->SetFont('DejaVu', '', 10);
        $pdf->Cell(15, $rowHeight, $data['qty'], 1, 0, 'C');
        $pdf->Cell(40, $rowHeight, $data['partsize'], 1, 0, 'C');
        $pdf->Cell(40, $rowHeight, $data['travsize'], 1, 0, 'C');
        $pdf->Cell(30, $rowHeight, number_format($data['cubic'], 3), 1, 1, 'C');
        
        $total_malotes += $data['qty'];
        $currentY = $pdf->GetY();
    }
    
    // Adicionar linha de totais
    if ($currentY + $rowHeight > $maxY) {
        // Se não couber, adicionar rodapé e nova página
        addFooter($pdf, $current_page, $total_pages);
        $pdf->AddPage();
        $current_page++;
        $currentY = addFullHeader($pdf);
    }
    
    // Adicionar linha de totais
    if ($currentY + $rowHeight > $maxY) {
        addFooter($pdf, $current_page, $total_pages);
        $pdf->AddPage();
        $current_page++;
        $currentY = addFullHeader($pdf);
    }

    // Linha de totais
    $pdf->SetX(15);
    $pdf->SetFont('DejaVu', 'B', 10);
    $pdf->Cell(15, $rowHeight, $total_malotes, 1, 0, 'C');
    $pdf->Cell(80, $rowHeight, '', 0, 0, 'C');
    $pdf->Cell(30, $rowHeight, number_format($total_cubic, 3), 1, 1, 'C');
    
    // Adicionar rodapé apenas se estiver na última página
    if ($current_page == $total_pages) {
        addFooter($pdf, $current_page, $total_pages);
    }
    
    $pdf->Output();
} else {
    echo "Nenhuma linha selecionada.";
}