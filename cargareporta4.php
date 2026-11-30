<?php
// Initialize the session
require_once "reports/tfpdf.php";
require_once "config.php";
checkAuth();

// Check if the nprod parameter is set
if (isset($_GET['carga'])) {
    $cargaid = $_GET['carga'];
} else {
    echo 'Não especificou a Carga.';
    header("refresh:2;url=index.php");
    exit;
}

$cubic1 = $cubic2 = $cubic = $total_pcs = 0;

$sql = "SELECT * FROM tblcargas WHERE CargasID = '$cargaid'";
$result = $link->query($sql);
$row = $result->fetch_assoc();
$clienteid = $row['Cliente'];
$carga = $row['Carga'];
$certid =  $row['Certificado'];
$obs = $row['Obs'];

$sql_cert = "SELECT descript, Certificado FROM tblcertificados WHERE Estado = 1 AND certification = ?";
$stmt_cert = $link->prepare($sql_cert);
$stmt_cert->bind_param("i", $certid);
$stmt_cert->execute();
$stmt_cert->bind_result($descript, $certificate);
$stmt_cert->fetch();
$stmt_cert->close();

$sql_cli = "SELECT * FROM tblclientes WHERE ClienteID = '$clienteid'";
$result_cli = $link->query($sql_cli);
$row_cli = $result_cli->fetch_assoc();
$cliente = $row_cli['Nome'];
$codigo = $row_cli['Codigo'];
$abreviado = $row_cli['Abreviado'];
if ($row['Data']=='0000-00-00'){
    $data = '';
} else {
    $data = date("d-m-Y", strtotime($row['Data']));
}

$pdf = new tFPDF('P','mm','A4');

$pdf->AddFont('DejaVu','','DejaVuSansCondensed.ttf',true);
$pdf->AddFont('DejaVu','B','DejaVuSansCondensed-Bold.ttf',true);
$pdf->AddPage();
$pdf->Image('img/SLamelasLogo.png',10,10,100);
$pdf->Ln(15);
$pdf->SetFont('DejaVu', 'B', 11);
$pdf->Cell(14, 5, 'Carga:');
$pdf->SetFont('DejaVu', '', 11);
$pdf->Cell(30, 5, $carga,0,0,'');
$pdf->SetFont('DejaVu', 'B', 11);
$pdf->Cell(14, 5, 'Data:');
$pdf->SetFont('DejaVu', '', 11);
$pdf->Cell(25, 5, $data,0,0,'');

if ($certid > 1){
    $pdf->SetFont('DejaVu', 'B', 11);
    $pdf->Cell(25, 5, 'Certificação:');
    $pdf->SetFont('DejaVu', '', 11);
    $pdf->Cell(30, 5, $descript,0,0,'');
    $pdf->Cell(40, 5, $certificate,0,0,'');
}

$pdf->Ln(8);
$pdf->SetFont('DejaVu', 'B', 11);
$pdf->Cell(16, 5, 'Cliente:');
$pdf->SetFont('DejaVu', '', 11);
if ($abreviado){
    $pdf->Cell(74, 5, $abreviado . ' - ' . $codigo);
} else {
    $pdf->Cell(74, 5, $cliente . ' - ' . $codigo);
}
if ($obs){
    $pdf->Cell(100, 5, $obs);
}
$pdf->Ln(8);
$pdf->SetFont('DejaVu', 'B', 11);
$pdf->Cell(10, 6, 'Mal.',1,0,'C');
$pdf->Cell(40, 6, 'Madeira',1,0,'C');
$pdf->Cell(40, 6, 'Travamentos',1,0,'C');
$pdf->Cell(25, 6, 'Total Peças',1,0,'C');
$pdf->Cell(25, 6, 'Total m³',1,0,'C');
$pdf->Cell(50, 6, 'Passaportes',1,0,'C');
$pdf->Ln();

$sql_tot = "SELECT * FROM tblmalotes WHERE Carga = '$cargaid'";
$result_tot = $link->query($sql_tot);
$mal_tot = $result_tot->num_rows;


$pdf->SetFont('DejaVu', '', 10);
// Initial query to fetch all relevant data grouped by sizes
$pdf->SetFont('DejaVu', '', 10);
// Initial query to fetch all relevant data grouped by sizes
$sql_mal = "SELECT * FROM tblmalotes WHERE Carga = '$cargaid' GROUP BY Partsize, Travsize ORDER BY Part_length, Part_width, Part_thick, Part_qual ASC, Part_num DESC";
$result_mal = $link->query($sql_mal);

if (!$result_mal) {
    die("Query failed: " . $link->error);
}

while ($row_mal = $result_mal->fetch_assoc()) {
    $part_qual = $row_mal['Part_qual'];
    $part_num = $row_mal['Part_num'];
    $part_length = $row_mal['Part_length'];
    $part_width = $row_mal['Part_width'];
    $part_thick = $row_mal['Part_thick'];
    $trav_qual = $row_mal['Trav_qual'];
    $trav_num = $row_mal['Trav_num'];
    $trav_length = $row_mal['Trav_length'];
    $trav_width = $row_mal['Trav_width'];
    $trav_thick = $row_mal['Trav_thick'];

    $partsize = $row_mal['Partsize'];
    $travsize = $trav_num == 0 ? '' : $row_mal['Travsize'];
    $part_cubic = $part_num * $part_length * $part_width * $part_thick;

    // Pre-compute quantities once for each Partsize
    $qty_query = "
    SELECT COUNT(*) AS qty 
    FROM tblmalotes 
    WHERE Carga = '$cargaid' 
      AND Partsize = '$partsize' 
      AND Travsize = '$travsize'";
    $result_qty = $link->query($qty_query);
    $qty_row = $result_qty->fetch_assoc();
    $qty = $qty_row['qty'];

    // Compute travamentos cubic values
    $trav_cubic = $trav_num == 0 ? 0 : $trav_num * $trav_length * $trav_width * $trav_thick;

    // Calculate total cubic and pieces
    $line_cubic = $qty * ($part_cubic + $trav_cubic);
    $pcs = $qty * ($part_num + $trav_num);
    $total_pcs += $pcs;

    // Quality-based cubic calculations
    $cubic1 += $part_qual == 1 ? $part_cubic * $qty : 0;
    $cubic2 += $part_qual != 1 ? $part_cubic * $qty : 0;

    $cubic1 += $trav_qual == 1 ? $trav_cubic * $qty : 0;
    $cubic2 += $trav_qual != 1 ? $trav_cubic * $qty : 0;

    // Obter passaportes para esta medida específica
    $passaportes_medida = '';
    $sql_pass_medida = "
    SELECT passaporte 
    FROM tblmalotes 
    WHERE Carga = '$cargaid' 
      AND Partsize = '$partsize' 
      AND Travsize = '$travsize'
    ORDER BY passaporte";
    $result_pass_medida = $link->query($sql_pass_medida);
    
    $passaportes_array = array();
    while($row_pass = $result_pass_medida->fetch_assoc()) {
        if (!empty($row_pass['passaporte'])) {
            $passaportes_array[] = $row_pass['passaporte'];
        }
    }
    
    // Processar os passaportes para criar o resumo
    if (!empty($passaportes_array)) {
        sort($passaportes_array);
        $grupos = array();
        $inicio = $passaportes_array[0];
        $fim = $passaportes_array[0];
        $count = 1;
        
        for ($i = 1; $i < count($passaportes_array); $i++) {
            if ($passaportes_array[$i] == $fim + 1) {
                $fim = $passaportes_array[$i];
                $count++;
            } else {
                if ($count == 1) {
                    $grupos[] = "(1)$inicio";
                } else {
                    $grupos[] = "($count)$inicio-$fim";
                }
                $inicio = $passaportes_array[$i];
                $fim = $passaportes_array[$i];
                $count = 1;
            }
        }
        
        // Adicionar o último grupo
        if ($count == 1) {
            $grupos[] = "(1)$inicio";
        } else {
            $grupos[] = "($count)$inicio-$fim";
        }
        
        $passaportes_medida = implode(" ", $grupos);
    }

    $pdf->SetFont('DejaVu', '', 11);
    $pdf->Cell(10, 5, $qty,1,0,'C');
    $pdf->Cell(40, 5, $partsize,1,0,'C');
    $pdf->Cell(40, 5, $travsize,1,0,'C');
    $pdf->Cell(25, 5, $pcs,1,0,'C');
    $pdf->Cell(25, 5, round($line_cubic / 1000000000, 3),1,0,'C');
    $pdf->SetFont('DejaVu', '', 8);
    $pdf->MultiCell(50, 5, $passaportes_medida,1,'L');
}

$cubic1a = round($cubic1 / 1000000000, 3) . ' m³';
$cubic2a = round($cubic2 / 1000000000, 3) . ' m³';

$cubic = round(($cubic1 + $cubic2) / 1000000000, 3);
$pdf->SetFont('DejaVu', '', 11);
$pdf->Cell(10, 5, $mal_tot,1,0,'C');
$pdf->Cell(80, 5, ' ',0,0,'C');
$pdf->Cell(25, 5, $total_pcs,1,0,'C');
$pdf->Cell(25, 5, $cubic,1,0,'C');
$pdf->Ln(10);

$pdf->SetFont('DejaVu', 'B', 11);
$pdf->Cell(45, 5, 'Total madeira de 1ª:');
$pdf->SetFont('DejaVu', '', 11);
$pdf->Cell(45, 5, $cubic1a,0,0,'T');
$pdf->Ln();
$pdf->SetFont('DejaVu', 'B', 11);
$pdf->Cell(45, 5, 'Total madeira de 2ª:');
$pdf->SetFont('DejaVu', '', 11);
$pdf->Cell(45, 5, $cubic2a,0,0,'T');
$pdf->Ln(10);

// Consulta SQL para buscar os passaportes e lotes da carga
$sql_pass = "SELECT passaporte, lote FROM tblmalotes WHERE carga = '$cargaid' ORDER BY lote, passaporte";

// Executando a consulta
$result_pass = $link->query($sql_pass);

// Arrays para armazenar os dados
$sequencias = [];
$current_lote = null;
$current_sequence = [];

while($row_pass = $result_pass->fetch_assoc()) {
    $passaporte = $row_pass['passaporte'];
    $lote = $row_pass['lote'];

    // Se mudar de lote, cria uma nova sequência
    if ($current_lote !== $lote) {
        if (!empty($current_sequence)) {
            $sequencias[] = [
                'lote' => $current_lote,
                'sequence' => $current_sequence
            ];
        }
        $current_lote = $lote;
        $current_sequence = [];
    }
    
    $current_sequence[] = $passaporte;
}

// Adiciona a última sequência
if (!empty($current_sequence)) {
    $sequencias[] = [
        'lote' => $current_lote,
        'sequence' => $current_sequence
    ];
}

$passaportes = '';

foreach ($sequencias as $seq) {
    $sequence = $seq['sequence'];
    $loteid = $seq['lote'];
    $count = count($sequence);

    if ($loteid != 0) {
        $sql_lot = mysqli_query($link, "SELECT Lote FROM tbllotes WHERE LoteID = '$loteid'");
        $row_lot = mysqli_fetch_assoc($sql_lot);
        $lote = $row_lot['Lote'];

        // Ordena a sequência
        sort($sequence);
        
        // Processa a sequência
        $groups = [];
        $start = $sequence[0];
        $prev = $sequence[0];
        
        for ($i = 1; $i < count($sequence); $i++) {
            if ($sequence[$i] == $prev + 1) {
                $prev = $sequence[$i];
            } else {
                if ($start == $prev) {
                    $groups[] = $start;
                } else {
                    $groups[] = $start.'-'.$prev;
                }
                $start = $sequence[$i];
                $prev = $sequence[$i];
            }
        }
        
        // Adiciona o último grupo
        if ($start == $prev) {
            $groups[] = $start;
        } else {
            $groups[] = $start.'-'.$prev;
        }
        
        // Formata os grupos
        $formatted = implode('+', $groups);
        $passaportes .= "($count)$formatted Lote $lote ";
    }
}

$pdf->SetFont('DejaVu', 'B', 11);
$pdf->Cell(30, 5, 'Passaportes',1,0,'C');
$pdf->Ln();
$pdf->SetFont('DejaVu', '', 10);
$pdf->MultiCell(190, 5, $passaportes,1);

$pdf->Output();

$link->close();
?>