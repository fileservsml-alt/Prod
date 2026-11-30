<?php
// Initialize the session
require_once "reports/tfpdf.php";
require_once "config.php";
checkAuth();

// Get parameters from POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $diametro = $_POST['diametro'] ?? 200;
    $lp = $_POST['lp'] ?? 150;
    $ep = $_POST['ep'] ?? 20;
    $ls = $_POST['ls'] ?? 100;
    $es = $_POST['es'] ?? 20;
    $kerf = $_POST['kerf'] ?? 3.5;
    $num_tabuas = $_POST['num_tabuas'] ?? 0;
    $aproveitamento = $_POST['aproveitamento'] ?? 0;
    $desperdicio = $_POST['desperdicio'] ?? 0;
    $linhas_cant = $_POST['linhas_cant'] ?? 1;
    $tabuas_json = $_POST['tabuas'] ?? '[]';
    $tabuas = json_decode($tabuas_json, true);
} else {
    echo 'Método não permitido.';
    header("refresh:2;url=optimizacao.php");
    exit;
}

// Create new PDF
$pdf = new tFPDF('P', 'mm', 'A4');
$pdf->AddFont('DejaVu', '', 'DejaVuSansCondensed.ttf', true);
$pdf->AddFont('DejaVu', 'B', 'DejaVuSansCondensed-Bold.ttf', true);
$pdf->AddPage();

// Logo and Header
$pdf->Image('img/SLamelasLogo.png', 10, 10, 100);
$pdf->Ln(15);

// Title
$pdf->SetFont('DejaVu', 'B', 14);
$pdf->Cell(0, 10, 'Relatório de Otimização de Corte de Madeira', 0, 1, 'C');
$pdf->Ln(5);

// Date and Time
$pdf->SetFont('DejaVu', '', 9);
$pdf->Cell(0, 5, 'Data de emissão: ' . date('d-m-Y H:i:s'), 0, 1, 'R');
$pdf->Ln(5);

// Parameters Section
$pdf->SetFont('DejaVu', 'B', 11);
$pdf->Cell(0, 8, 'Parâmetros de Entrada', 0, 1, 'L');
$pdf->SetFont('DejaVu', '', 10);

// Create table for parameters
$pdf->SetFillColor(240, 240, 240);
$pdf->Cell(60, 8, 'Diâmetro do tronco:', 1, 0, 'L', true);
$pdf->Cell(130, 8, $diametro . ' mm', 1, 1, 'L');

$pdf->Cell(60, 8, 'Tábua Principal (LxE):', 1, 0, 'L', true);
$pdf->Cell(130, 8, $lp . ' × ' . $ep . ' mm', 1, 1, 'L');

$pdf->Cell(60, 8, 'Tábua Secundária (LxE):', 1, 0, 'L', true);
$pdf->Cell(130, 8, $ls . ' × ' . $es . ' mm', 1, 1, 'L');

$pdf->Cell(60, 8, 'Espessura do Corte:', 1, 0, 'L', true);
$pdf->Cell(130, 8, $kerf . ' mm', 1, 1, 'L');

$pdf->Ln(5);

// Results Section
$pdf->SetFont('DejaVu', 'B', 11);
$pdf->Cell(0, 8, 'Resultados da Otimização', 0, 1, 'L');
$pdf->SetFont('DejaVu', '', 10);

// Count boards by type
$principais = 0;
$secundarias = 0;
foreach ($tabuas as $tabua) {
    if ($tabua['tipo'] === 'P') {
        $principais++;
    } else {
        $secundarias++;
    }
}

$pdf->SetFillColor(240, 240, 240);
$pdf->Cell(60, 8, 'Total de tábuas:', 1, 0, 'L', true);
$pdf->Cell(130, 8, $num_tabuas, 1, 1, 'L');

$pdf->Cell(60, 8, 'Tábuas Principais:', 1, 0, 'L', true);
$pdf->Cell(130, 8, $principais . ' (' . $lp . '×' . $ep . 'mm)', 1, 1, 'L');

$pdf->Cell(60, 8, 'Tábuas Secundárias:', 1, 0, 'L', true);
$pdf->Cell(130, 8, $secundarias . ' (' . $ls . '×' . $es . 'mm)', 1, 1, 'L');

$pdf->Cell(60, 8, 'Aproveitamento:', 1, 0, 'L', true);
$pdf->Cell(130, 8, number_format($aproveitamento, 2) . '%', 1, 1, 'L');

$pdf->Cell(60, 8, 'Desperdício:', 1, 0, 'L', true);
$pdf->Cell(130, 8, number_format($desperdicio, 2) . '%', 1, 1, 'L');

$pdf->Ln(5);

// Canvas image (if provided)
if (isset($_POST['canvas_image']) && !empty($_POST['canvas_image'])) {
    $canvas_image = $_POST['canvas_image'];
    $canvas_image = str_replace('data:image/png;base64,', '', $canvas_image);
    $canvas_image = str_replace(' ', '+', $canvas_image);
    $image_data = base64_decode($canvas_image);
    
    // Save temporary file
    $temp_file = tempnam(sys_get_temp_dir(), 'canvas_') . '.png';
    file_put_contents($temp_file, $image_data);
    
    $pdf->SetFont('DejaVu', 'B', 11);
    $pdf->Cell(0, 8, 'Representação Visual do Corte', 0, 1, 'L');
    $pdf->Ln(2);
    
    // Calculate image position (centered)
    $page_width = 210;
    $img_width = 100;
    $x = ($page_width - $img_width) / 2;
    
    $pdf->Image($temp_file, $x, $pdf->GetY(), $img_width);
    $pdf->Ln(85); // Move down after image
    
    // Delete temporary file
    unlink($temp_file);
}

// Output PDF
$pdf->Output('I', 'relatorio_otimizacao_' . date('Ymd_His') . '.pdf');
exit;
?>