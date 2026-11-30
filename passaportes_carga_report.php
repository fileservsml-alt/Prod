<?php
require_once "reports/tfpdf.php";
require_once "config.php";
checkAuth();

if (!isset($_GET['carga'])) {
    echo 'Lote não especificado.';
    header("refresh:2;url=index.php");
    exit;
}

$cargaid = $_GET['carga'];

// Função para gerar uma página do PDF para cada malote
function gerarPaginaMalote($pdf, $partsize, $travsize, $passaporte, $lote_str, $data) {
    $pdf->AddPage();

    // Cabeçalho
    $pdf->Image('img/SMLamelasLogo_PB.png', 2, 2, 120);
    $pdf->SetXY(1, 15);
    $pdf->SetFont('DejaVu', '', 9);
    $pdf->MultiCell(90, 5, "Rua Agostinho Pereira, 1\n3600-275 Castro Daire\nTel: +351 232 373 154\nwww.smlamelas.com\nsmlamelas@gmail.com");
	$pdf->SetXY(1, 40);
	$pdf->SetFont('DejaVu', '', 12);
	$pdf->Cell(90, 9, $data);

    // Dados do Passaporte
    $pdf->SetFillColor(0, 0, 0);
    $pdf->Rect(47, 16, 75, 30, 'DF');
    $pdf->SetFillColor(255, 255, 255);
    $pdf->Rect(47.5, 16.5, 74, 29, 'DF');
    $pdf->Image('img/CEE.png', 48, 17, 19.5);

    $pdf->SetXY(67, 16);
    $pdf->SetFont('DejaVu', '', 13);
    $pdf->MultiCell(55, 8, 'Passaporte Fitossanitário /Plant Passport', 0, 'C');

    $pdf->SetXY(49, 38);
    $pdf->SetFont('DejaVu', 'B', 13);
    $pdf->Cell(3, 8, 'A', 0, 0, 'C');
    $pdf->SetFont('DejaVu', 'I', 12);
    $pdf->Cell(11, 8, 'Pinus');
    $pdf->SetFont('DejaVu', '', 12);
    $pdf->Cell(7, 8, 'L.');
    $pdf->SetFont('DejaVu', 'B', 13);
    $pdf->Cell(3, 8, 'B', 0, 0, 'C');
    $pdf->SetFont('DejaVu', '', 12);
    $pdf->Cell(18.5, 8, 'PT-4331');
    $pdf->SetFont('DejaVu', 'B', 13);
    $pdf->Cell(3, 8, 'C', 0, 0, 'C');
    $pdf->SetFont('DejaVu', '', 12);
    $pdf->Cell(16.5, 8, $lote_str); // Lote/Estufa
    $pdf->SetFont('DejaVu', 'B', 13);
    $pdf->Cell(3, 8, 'D', 0, 0, 'C');
    $pdf->SetFont('DejaVu', '', 12);
    $pdf->Cell(5, 8, 'PT');

    // Dados do Produto FKR
	$pdf->Image('img/Box_Produto.png',55,58,70);

    // Dados do Malote
    $pdf->SetXY(1, 48);
    $pdf->SetFont('DejaVu', '', 30);
    $pdf->Cell(100, 10, $partsize); // Partsize (Madeira)
    $pdf->SetXY(1, 58);
    $pdf->SetFont('DejaVu', '', 15);
    $pdf->Cell(30, 10, $travsize); // Travsize (Travamentos)
    $pdf->SetXY(1, 78);
    $pdf->SetFont('DejaVu', 'B', 20);
    $pdf->Cell(30, 10, 'S/N:');
    $pdf->SetXY(1, 88);
    $pdf->SetFont('DejaVu', 'B', 25);
    $pdf->Cell(30, 10, $passaporte); // Passaporte
}

// Criar o PDF
$pdf = new tFPDF('L', 'mm', array(126, 100)); // Definindo o tamanho personalizado da página (126 mm x 100 mm)
$pdf->SetMargins(0, 0, 0); // Margens esquerda, superior e direita
$pdf->SetAutoPageBreak(false); // Desativa o auto page break para evitar margens inferiores
$pdf->AddFont('DejaVu', '', 'DejaVuSansCondensed.ttf', true);
$pdf->AddFont('DejaVu', 'B', 'DejaVuSansCondensed-Bold.ttf', true);
$pdf->AddFont('DejaVu', 'I', 'DejaVuSansCondensed-Oblique.ttf', true);

// Busca os malotes do lote
$sql_malote = "SELECT * FROM tblmalotes WHERE Carga = ? ORDER BY Passaporte";
$stmt_malote = $link->prepare($sql_malote);
$stmt_malote->bind_param("i", $cargaid);
$stmt_malote->execute();
$result_malote = $stmt_malote->get_result();

if (!$result_malote || $result_malote->num_rows === 0) {
    die("Nenhum malote encontrado para este lote.");
}

// Gera uma página para cada malote
while ($row_malote = $result_malote->fetch_assoc()) {
    $part_qual = $row_malote['Part_qual'];
    $part_num = $row_malote['Part_num'];
    $part_length = $row_malote['Part_length'];
    $part_width = $row_malote['Part_width'];
    $part_thick = $row_malote['Part_thick'];
    $trav_qual = $row_malote['Trav_qual'];
    $trav_num = $row_malote['Trav_num'];
    $trav_length = $row_malote['Trav_length'];
    $trav_width = $row_malote['Trav_width'];
    $trav_thick = $row_malote['Trav_thick'];
    if ($part_qual == 1){
        $partsize = $part_num . 'p ' . $part_length . 'X' . $part_width . 'X' . $part_thick;
    } else {
        $partsize = $row_malote['Partsize'];
    }
    if ($trav_qual == 1){
        $travsize = $trav_num . 'p ' . $trav_length . 'X' . $trav_width . 'X' . $trav_thick;
    } else {
        $travsize = $row_malote['Travsize'];
    }
    $passaporte = str_pad($row_malote['Passaporte'], 7, '0', STR_PAD_LEFT); // Preenche com zeros à esquerda
    $loteid = $row_malote['Lote'];
    // Busca os dados do lote
    $sql_lote = "SELECT * FROM tbllotes WHERE LoteID = ?";
    $stmt_lote = $link->prepare($sql_lote);
    $stmt_lote->bind_param("i", $loteid);
    $stmt_lote->execute();
    $result_lote = $stmt_lote->get_result();

    if (!$result_lote || $result_lote->num_rows === 0) {
        die("Lote não encontrado.");
    }

    $row_lote = $result_lote->fetch_assoc();
    $lote = $row_lote['Lote'];
    $data = $row_lote['Data'];
    $estufa = $row_lote['Estufa'];
    $lote_str = $lote . '/' . $estufa;

    gerarPaginaMalote($pdf, $partsize, $travsize, $passaporte, $lote_str, $data);
}

// Saída do PDF
$pdf->Output('I', 'relatorio_malotes.pdf'); // Exibe o PDF no navegador
?>