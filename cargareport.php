<?php
require_once "vendor/autoload.php"; // autoload do Composer (mPDF)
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

function calcularAlturaTotal($link, $cargaid) {
    $alturaTotal = 40;
    $alturaPorLinha = 5;
    $alturaPassaportesPorLinha = 5;

    $sql_grupos = "SELECT COUNT(*) as total 
                  FROM (SELECT Partsize, Travsize 
                        FROM tblmalotes 
                        WHERE Carga = '$cargaid' 
                        GROUP BY Partsize, Travsize) as grupos";
    $result_grupos = $link->query($sql_grupos);
    $row_grupos = $result_grupos->fetch_assoc();
    $numGrupos = $row_grupos['total'];

    $alturaTotal += $numGrupos * $alturaPorLinha;

    $sql_pass = "SELECT passaporte FROM tblmalotes WHERE carga = '$cargaid' ORDER BY passaporte";
    $result_pass = $link->query($sql_pass);

    $passaportes = [];
    while($row = $result_pass->fetch_assoc()) {
        $passaportes[] = $row['passaporte'];
    }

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

    $linhasPassaportes = ceil(count($gruposPassaportes) / 6);
    $alturaTotal += $linhasPassaportes * $alturaPassaportesPorLinha;

    $alturaTotal += 20;

    return $alturaTotal;
}

$alturaEstimada = calcularAlturaTotal($link, $cargaid);
$alturaMaximaPagina = 110; // Para A5 landscape

// --- Definir formato/orientação (equivalente ao "new tFPDF('P','mm','A4')") ---
if ($alturaEstimada > $alturaMaximaPagina) {
    $formatoPdf = 'A4';
    $larguraTabela = 190; // mm úteis, igual ao original
} else {
    $formatoPdf = 'A5-L';
    $larguraTabela = 190; // mantemos as mesmas proporções relativas
}

// --- Percentagens das colunas, calculadas a partir das larguras originais em mm (soma 190mm) ---
// Mal.=10 | Madeira=40 | Travamentos=40 | Total Peças=25 | Total m³=25 | Passaportes=50
$colMal    = round(10 / 190 * 100, 2);
$colMad    = round(40 / 190 * 100, 2);
$colTrav   = round(40 / 190 * 100, 2);
$colPcs    = round(25 / 190 * 100, 2);
$colCubico = round(25 / 190 * 100, 2);
$colPass   = round(50 / 190 * 100, 2);

$mal_html = '';

// SQL: total de malotes
$sql_tot = "SELECT * FROM tblmalotes WHERE Carga = '$cargaid'";
$result_tot = $link->query($sql_tot);
$mal_tot = $result_tot->num_rows;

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

    $qty_query = "
    SELECT COUNT(*) AS qty 
    FROM tblmalotes 
    WHERE Carga = '$cargaid' 
      AND Partsize = '$partsize' 
      AND Travsize = '$travsize'";
    $result_qty = $link->query($qty_query);
    $qty_row = $result_qty->fetch_assoc();
    $qty = $qty_row['qty'];

    $trav_cubic = $trav_num == 0 ? 0 : $trav_num * $trav_length * $trav_width * $trav_thick;

    $line_cubic = $qty * ($part_cubic + $trav_cubic);
    $pcs = $qty * ($part_num + $trav_num);
    $total_pcs += $pcs;

    $cubic1 += $part_qual == 1 ? $part_cubic * $qty : 0;
    $cubic2 += $part_qual != 1 ? $part_cubic * $qty : 0;

    $cubic1 += $trav_qual == 1 ? $trav_cubic * $qty : 0;
    $cubic2 += $trav_qual != 1 ? $trav_cubic * $qty : 0;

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

        if ($count == 1) {
            $grupos[] = "(1)$inicio";
        } else {
            $grupos[] = "($count)$inicio-$fim";
        }

        $passaportes_medida = implode(" ", $grupos);
    }

    // --- Linha da tabela em HTML (substitui os Cell/MultiCell) ---
    $mal_html .= '<tr>
        <td class="center">' . htmlspecialchars($qty) . '</td>
        <td class="center">' . htmlspecialchars($partsize) . '</td>
        <td class="center">' . htmlspecialchars($travsize) . '</td>
        <td class="center">' . htmlspecialchars($pcs) . '</td>
        <td class="center">' . round($line_cubic / 1000000000, 3) . '</td>
        <td class="passaportes">' . nl2br(htmlspecialchars($passaportes_medida)) . '</td>
    </tr>';
}

$cubic1a = round($cubic1 / 1000000000, 3) . ' m³';
$cubic2a = round($cubic2 / 1000000000, 3) . ' m³';
$cubic = round(($cubic1 + $cubic2) / 1000000000, 3);

// --- Consulta dos passaportes/lotes para a tabela final ---
$sql_pass = "SELECT passaporte, lote FROM tblmalotes WHERE carga = '$cargaid' ORDER BY lote, passaporte";
$result_pass = $link->query($sql_pass);

$sequencias = [];
$current_lote = null;
$current_sequence = [];

while($row_pass = $result_pass->fetch_assoc()) {
    $passaporte = $row_pass['passaporte'];
    $lote = $row_pass['lote'];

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

        sort($sequence);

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

        if ($start == $prev) {
            $groups[] = $start;
        } else {
            $groups[] = $start.'-'.$prev;
        }

        $formatted = implode('+', $groups);
        $passaportes .= "($count)$formatted <b>Lote $lote</b> ";
    }
}

// ==========================================================
// A PARTIR DAQUI: geração do PDF com mPDF (substitui o tFPDF)
// ==========================================================

$tempDir = __DIR__ . '/tmp/mpdf';
if (!is_dir($tempDir)) {
    mkdir($tempDir, 0775, true);
}

$mpdfOptions = [
    'tempDir' => $tempDir,
    'margin_left' => 10,
    'margin_right' => 10,
    'margin_top' => 5,
    'margin_bottom' => 10,
];

if ($formatoPdf === 'A4') {
    $mpdfOptions['format'] = 'A4';
    $mpdfOptions['orientation'] = 'P';
} else {
    $mpdfOptions['format'] = 'A5-L'; // A5 paisagem
}

$mpdf = new \Mpdf\Mpdf($mpdfOptions);

$logoPath = __DIR__ . '/img/SLamelasLogo.png'; // ajusta o caminho conforme necessário

// --- Bloco de cabeçalho (Carga / Data / Certificação / Cliente / Obs) ---
$certificacaoHtml = '';
if ($certid > 1) {
    $certificacaoHtml = '
        <b>Certificação: </b><span style="color: red;">' . htmlspecialchars($descript) . ' ' . htmlspecialchars($certificate) . '</span>
    ';
}

$clienteNome = $abreviado ? $abreviado . ' - ' . $codigo : $cliente . ' - ' . $codigo;

$topoHtml = '
    <img src="' . $logoPath . '" style="width:300px;"><br>
    <table style="width:100%; border:0; margin-top:8px;">
        <tr>
            <td style="border:0;"><b>Carga:</b> ' . htmlspecialchars($carga) . '</td>
            <td style="border:0;">' . $certificacaoHtml . '</td>
        </tr>
    </table>
    <table style="width:100%; border:0; margin-top:4px; margin-bottom:8px;">
        <tr>
            <td style="border:0;"><b>Cliente:</b> ' . htmlspecialchars($clienteNome) . '</td>
            <td style="border:0;">' . htmlspecialchars($obs) . '</td>
        </tr>
    </table>
';

// --- Tabela principal ---
$tabelaHtml = '
    <table style="width:100%; border-collapse:collapse;">
        <colgroup>
            <col style="width:' . $colMal . '%;">
            <col style="width:' . $colMad . '%;">
            <col style="width:' . $colTrav . '%;">
            <col style="width:' . $colPcs . '%;">
            <col style="width:' . $colCubico . '%;">
            <col style="width:' . $colPass . '%;">
        </colgroup>
        <thead>
            <tr>
                <th class="center">Mal.</th>
                <th class="center">Madeira</th>
                <th class="center">Travamentos</th>
                <th class="center">Total Peças</th>
                <th class="center">Total m³</th>
                <th class="center">Passaportes</th>
            </tr>
        </thead>
        <tbody>
            ' . $mal_html . '
            <tr>
                <td class="center"><b>' . $mal_tot . '</b></td>
                <td colspan="2" style="border:0;"></td>
                <td class="center"><b>' . $total_pcs . '</b></td>
                <td class="center"><b>' . $cubic . '</b></td>
                <td style="border:0;"></td>
            </tr>
        </tbody>
    </table>
';

// --- Totais de madeira 1ª/2ª ---
$totaisHtml = '
    <table style="width:100%; border:0; margin-top:10px;">
        <tr>
            <td style="border:0;"><b>Total madeira de 1ª:</b> ' . $cubic1a . '</td>
        </tr>
        <tr>
            <td style="border:0;"><b>Total madeira de 2ª:</b> ' . $cubic2a . '</td>
        </tr>
    </table>
';

// --- Tabela final de passaportes por lote ---
$passaportesHtml = '
    <table style="width:100%; border-collapse:collapse; margin-top:10px;">
        <tr>
            <th class="center" style="width:100%;">Passaportes</th>
        </tr>
        <tr>
            <td style="font-size:9pt;">' . nl2br($passaportes) . '</td>
        </tr>
    </table>
';

// Rodapé repetido em todas as páginas
$mpdf->SetHTMLFooter('
    <div style="text-align:center; font-size:8pt; font-style:italic;">
        Relatório gerado em ' . date('d/m/Y H:i:s') . ' | Página {PAGENO} de {nbpg}
    </div>
');

// --- CSS ---
$css = '
    body { font-family: DejaVuSansCondensed, sans-serif; font-size: 10pt; }
    .center { text-align: center; }
    table.bordered, table.bordered th, table.bordered td { border: 1px solid #000; }
    th, td { border: 1px solid #000; padding: 2px 4px; }
    .passaportes { font-size: 8pt; text-align: left; }
';

$mpdf->WriteHTML($css, \Mpdf\HTMLParserMode::HEADER_CSS);
$mpdf->WriteHTML($topoHtml, \Mpdf\HTMLParserMode::HTML_BODY);
$mpdf->WriteHTML($tabelaHtml, \Mpdf\HTMLParserMode::HTML_BODY);
$mpdf->WriteHTML($totaisHtml, \Mpdf\HTMLParserMode::HTML_BODY);
$mpdf->WriteHTML($passaportesHtml, \Mpdf\HTMLParserMode::HTML_BODY);

$mpdf->Output('Carga_' . $carga . '.pdf', \Mpdf\Output\Destination::INLINE);

$link->close();
?>