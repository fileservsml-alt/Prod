<?php
// Initialize the session
require_once "reports/tfpdf.php";
require_once "config.php";
checkAuth();

// Check if the nprod parameter is set
if (!isset($_GET['nprod'])) {
    echo 'Não especificou a Nota de Produção.';
    header("refresh:2;url=index.php");
    exit;
}

$nprodid = $_GET['nprod'];
$cubic1 = $cubic2 = $cubic = $total_pcs = 0;

function fetchNprodData($link, $nprodid) {
    $sql = "SELECT * FROM tblnprod WHERE NprodID = ?";
    $stmt = $link->prepare($sql);
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $link->error);
    }
    $stmt->bind_param("i", $nprodid);
    $stmt->execute();
    $result = $stmt->get_result();
    $nprod = $result->fetch_assoc();
    $stmt->close();
    return $nprod;
}

function fetchClientName($link, $clienteid) {
    $sql = "SELECT Nome FROM tblclientes WHERE ClienteID = ?";
    $stmt = $link->prepare($sql);
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $link->error);
    }
    $stmt->bind_param("i", $clienteid);
    $stmt->execute();
    $stmt->bind_result($cliente);
    $stmt->fetch();
    $stmt->close();
    return $cliente;
}

function fetchMalotes($link, $nprodid) {
    $sql = "SELECT * FROM tblmalotesnprod WHERE Nprod = ? AND Estado = 1";
    $stmt = $link->prepare($sql);
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $link->error);
    }
    $stmt->bind_param("i", $nprodid);
    $stmt->execute();
    $result = $stmt->get_result();
    $malotes = [];
    while ($row = $result->fetch_assoc()) {
        $malotes[] = $row;
    }
    $stmt->close();
    return $malotes;
}

function calcularAlturaTotal($link, $cargaid) {
    $alturaTotal = 40; // Altura inicial (cabeçalho, logo, etc.)
    $alturaPorLinha = 5; // Altura de cada linha de dados
    $alturaPassaportesPorLinha = 5; // Altura estimada para linhas de passaportes
    
    // 1. Calcular altura dos itens principais
    $sql_grupos = "SELECT COUNT(*) as total 
                  FROM (SELECT Partsize, Travsize 
                        FROM tblmalotes 
                        WHERE Carga = '$cargaid' 
                        GROUP BY Partsize, Travsize) as grupos";
    $result_grupos = $link->query($sql_grupos);
    $row_grupos = $result_grupos->fetch_assoc();
    $numGrupos = $row_grupos['total'];
    
    $alturaTotal += $numGrupos * $alturaPorLinha;
    
    // 2. Calcular altura dos passaportes agrupados
    $sql_pass = "SELECT passaporte FROM tblmalotes WHERE carga = '$cargaid' ORDER BY passaporte";
    $result_pass = $link->query($sql_pass);
    
    $passaportes = [];
    while($row = $result_pass->fetch_assoc()) {
        $passaportes[] = $row['passaporte'];
    }
    
    // Simular a compactação de sequências
    $gruposPassaportes = [];
    if (!empty($passaportes)) {
        sort($passaportes);
        $inicio = $passaportes[0];
        $fim = $passaportes[0];
        
        for ($i = 1; $i < count($passaportes); $i++) {
            if ($passaportes[$i] == $fim + 1) {
                $fim = $passaportes[$i];
            } else {
                $gruposPassaportes[] = ($inicio == $fim) ? "$inicio" : "$inicio-$fim";
                $inicio = $fim = $passaportes[$i];
            }
        }
        $gruposPassaportes[] = ($inicio == $fim) ? "$inicio" : "$inicio-$fim";
    }
    
    // Estimativa de linhas para passaportes (considerando 6 grupos por linha)
    $linhasPassaportes = ceil(count($gruposPassaportes) / 6);
    $alturaTotal += $linhasPassaportes * $alturaPassaportesPorLinha;
    
    // 3. Adicionar margem para totais e espaçamento
    $alturaTotal += 20;
    
    return $alturaTotal;
}

try {
    $row_nprod = fetchNprodData($link, $nprodid);
    if (!$row_nprod) {
        throw new Exception("Nota de Produção não encontrada.");
    }

    $clienteid = $row_nprod['Cliente'];
    $nprod = $row_nprod['Nprod'];
    $cliente = fetchClientName($link, $clienteid);

    $data = ($row_nprod['Data'] == '0000-00-00') ? '' : date("d-m-Y", strtotime($row_nprod['Data']));

    $alturaEstimada = calcularAlturaTotal($link, $cargaid);
    $alturaMaximaPagina = 130; // Para A5 landscape

    if ($alturaEstimada > $alturaMaximaPagina){
        $pdf = new tFPDF('P','mm','A4');
    } else {
        $pdf = new tFPDF('L','mm','A5');
    }
    $pdf->AddFont('DejaVu','','DejaVuSansCondensed.ttf',true);
    $pdf->AddFont('DejaVu','B','DejaVuSansCondensed-Bold.ttf',true);
    $pdf->AddPage();
    $pdf->Image('img/SLamelasLogo.png',10,10,100);
    $pdf->Ln(15);
    
    // Header information
    $pdf->SetFont('DejaVu', 'B', 11);
    $pdf->Cell(45, 5, 'Nota de Produção:');
    $pdf->SetFont('DejaVu', '', 11);
    $pdf->Cell(45, 5, $nprod,0,0,'T');
    $pdf->Ln(10);
    
    $pdf->SetFont('DejaVu', 'B', 11);
    $pdf->Cell(160, 5, 'Cliente');
    $pdf->Cell(30, 5, 'Data',0,0,'C');
    $pdf->Ln();
    $pdf->SetFont('DejaVu', '', 11);
    $pdf->Cell(160, 5, $cliente);
    $pdf->Cell(30, 5, $data,0,0,'C');
    $pdf->Ln(8);
    
    // Table header
    $pdf->SetFont('DejaVu', 'B', 11);
    $pdf->Cell(10, 10, 'Mal.',1,0,'C');
    $pdf->Cell(60, 10, 'Madeira',1,0,'C');
    $pdf->Cell(60, 10, 'Travamentos',1,0,'C');
    $pdf->Cell(30, 10, 'Total Peças',1,0,'C');
    $pdf->Cell(30, 10, 'Total m3',1,0,'C');
    $pdf->Ln();

    // Table content
    $pdf->SetFont('DejaVu', '', 10);
    $malotes = fetchMalotes($link, $nprodid);
    
    foreach ($malotes as $row_mal) {
        $qty = $row_mal['Qty'];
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

        $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
        $part_cubic = $part_num*$part_length*$part_width*$part_thick;

        if ($trav_num==0){
            $travsize = '';
            $trav_cubic = 0;
        } else {
            $travsize = "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª";
            $trav_cubic = $trav_num*$trav_length*$trav_width*$trav_thick;
        }

        $line_cubic = $qty*($part_cubic+$trav_cubic);
        $pcs = $qty*($part_num+$trav_num);
        $total_pcs += $pcs;

        if ($part_qual==1) {
            $cubic1 += $part_cubic * $qty;
        } else {
            $cubic2 += $part_cubic * $qty;
        }

        if ($trav_qual==1) {
            $cubic1 += $trav_cubic * $qty;
        } else {
            $cubic2 += $trav_cubic * $qty;
        }

        $pdf->Cell(10, 5, $qty,1,0,'C');
        $pdf->Cell(60, 5, $partsize,1,0,'C');
        $pdf->Cell(60, 5, $travsize,1,0,'C');
        $pdf->Cell(30, 5, $pcs,1,0,'C');
        $pdf->Cell(30, 5, round($line_cubic/1000000000,3),1,0,'C');
        $pdf->Ln();
    }

    // Totals
    $cubic = $cubic1 + $cubic2;
    $pdf->Cell(130, 5, ' ',0,0,'C');
    $pdf->Cell(30, 5, $total_pcs,1,0,'C');
    $pdf->Cell(30, 5, round($cubic/1000000000,3),1,0,'C');
    $pdf->Ln();

    $pdf->SetFont('DejaVu', 'B', 11);
    $pdf->Cell(45, 5, 'Total madeira de 1ª:');
    $pdf->SetFont('DejaVu', '', 11);
    $pdf->Cell(45, 5, round($cubic1/1000000000,3),0,0,'T');
    $pdf->Ln();
    $pdf->SetFont('DejaVu', 'B', 11);
    $pdf->Cell(45, 5, 'Total madeira de 2ª:');
    $pdf->SetFont('DejaVu', '', 11);
    $pdf->Cell(45, 5, round($cubic2/1000000000,3),0,0,'T');
    $pdf->Ln(10);

    $pdf->Output();

} catch (Exception $e) {
    die("Erro: " . $e->getMessage());
}

$conn->close();
?>