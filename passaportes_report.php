<?php
require_once "vendor/autoload.php"; // autoload do Composer (mPDF)
require_once "config.php";
checkAuth();

if (!isset($_GET['loteid'])) {
    echo 'Lote não especificado.';
    header("refresh:2;url=index.php");
    exit;
}

$loteid = $_GET['loteid'];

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

// Busca os malotes do lote
$sql_malote = "SELECT * FROM tblmalotes WHERE Lote = ? ORDER BY Passaporte";
$stmt_malote = $link->prepare($sql_malote);
$stmt_malote->bind_param("i", $loteid);
$stmt_malote->execute();
$result_malote = $stmt_malote->get_result();

if (!$result_malote || $result_malote->num_rows === 0) {
    die("Nenhum malote encontrado para este lote.");
}

// --- Função que gera o HTML de UMA etiqueta (equivalente a gerarPaginaMalote) ---
function gerarHtmlMalote($partsize, $travsize, $passaporte, $lote_str, $data, $isFirst) {
    $logoPath   = __DIR__ . '/img/SMLamelasLogo_PB.png';
    $ceePath    = __DIR__ . '/img/CEE.png';
    $boxPath    = __DIR__ . '/img/Box_Produto.png';

    $pageBreak = $isFirst ? '' : 'page-break-before: always;';

    $partsize   = htmlspecialchars($partsize);
    $travsize   = htmlspecialchars($travsize);
    $passaporte = htmlspecialchars($passaporte);
    $lote_str   = htmlspecialchars($lote_str);
    $data       = htmlspecialchars($data);

    return '
    <div style="position:relative; width:124mm; height:96mm; ' . $pageBreak . '">

        <!-- 1º: Logo (fundo) -->
        <div style="position:absolute; left:2mm; top:0mm; width:120mm; height:14mm;
                    background-image:url(' . $logoPath . '); background-size:contain; background-repeat:no-repeat;"></div>

        <!-- Bloco fixo: Morada+Data | Caixa do Passaporte -->
        <div style="position:absolute; left:2mm; top:0mm; width:124mm;">

            <!-- Coluna esquerda: Morada + Data -->
            <div style="float:left; width:40mm;">
                <div style="font-size:9pt; line-height:1.2; margin:0;">
                    Rua Agostinho Pereira, 1<br>
                    3600-275 Castro Daire<br>
                    Tel: +351 232 373 154<br>
                    www.smlamelas.com<br>
                    smlamelas@gmail.com
                </div>
                <div style="font-size:12pt; margin-top:6mm;">
                    ' . $data . '
                </div>
            </div>

            <!-- Coluna direita: Caixa branca do Passaporte -->
            <div style="float:left; width:79mm; margin-left:1mm; border:0.5mm solid #000; background-color:#fff; box-sizing:border-box; padding:1mm;">

                <!-- Linha 1: imagem CEE + título -->
                <div style="width:100%;">
                    <div style="float:left; width:19.5mm; height:19.5mm;
                                background-image:url(' . $ceePath . '); background-size:contain; background-repeat:no-repeat;"></div>
                    <div style="float:left; width:52mm; font-size:12pt; text-align:center; line-height:1.5; margin:0; padding:0;">
                        Passaporte Fitossanitário /Plant Passport
                    </div>
                </div>

                <!-- Linha 2: A Pinus L. B PT-4331 C 4244/1 D PT -->
                <div style="clear:both; width:100%; font-size:12pt; white-space:nowrap; margin-top:0.5mm;">
                    <b style="font-size:13pt;">A</b> <i>Pinus</i> L.
                    <b style="font-size:13pt;">B</b> PT-4331
                    <b style="font-size:13pt;">C</b> ' . $lote_str . '
                    <b style="font-size:13pt;">D</b> PT
                </div>
            </div>

            <div style="clear:both;"></div>
        </div>

        <!-- Madeira (Partsize) -->
        <div style="position:absolute; left:1mm; top:48mm; width:100mm; font-size:28pt;">
            ' . $partsize . '
        </div>

        <!-- Bloco: coluna esquerda (Travsize+S/N+Passaporte) | coluna direita (Imagem do Produto) -->
        <div style="position:absolute; left:1mm; top:58mm; width:122mm;">

            <!-- Coluna esquerda -->
            <div style="float:left; width:50mm;">
                <div style="font-size:15pt;">
                    ' . $travsize . '
                </div>
                <div style="font-size:20pt; font-weight:bold; margin-top:6mm;">
                    S/N:
                </div>
                <div style="font-size:25pt; font-weight:bold; margin-top:2mm;">
                    ' . $passaporte . '
                </div>
            </div>

            <!-- Coluna direita: Imagem do Produto -->
            <div style="float:left; width:70mm; height:36mm; margin-left:2mm margin-top:1mm;;
                        background-image:url(' . $boxPath . '); background-size:contain; background-repeat:no-repeat;"></div>
            <div style="clear:both;"></div>
        </div>

    </div>';
}

// --- Construir o HTML de todas as etiquetas ---
$htmlPaginas = '';
$isFirst = true;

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

    if ($part_qual == 1) {
        $partsize = $part_num . 'p ' . $part_length . 'X' . $part_width . 'X' . $part_thick;
    } else {
        $partsize = $row_malote['Partsize'];
    }
    if ($trav_qual == 1) {
        $travsize = $trav_num . 'p ' . $trav_length . 'X' . $trav_width . 'X' . $trav_thick;
    } else {
        $travsize = $row_malote['Travsize'];
    }
    $passaporte = str_pad($row_malote['Passaporte'], 7, '0', STR_PAD_LEFT);

    $htmlPaginas .= gerarHtmlMalote($partsize, $travsize, $passaporte, $lote_str, $data, $isFirst);
    $isFirst = false;
}

// --- Gerar o PDF ---
$tempDir = __DIR__ . '/tmp/mpdf';
if (!is_dir($tempDir)) {
    mkdir($tempDir, 0775, true);
}

$mpdf = new \Mpdf\Mpdf([
    'format' => [126, 100], // largura x altura em mm, igual ao array(126,100) do tFPDF
    'tempDir' => $tempDir,
    'margin_left' => 2,
    'margin_right' => 2,
    'margin_top' => 2,
    'margin_bottom' => 2,
    'margin_header' => 0,
    'margin_footer' => 0,
]);

$mpdf->WriteHTML($htmlPaginas);
$mpdf->Output('relatorio_malotes.pdf', \Mpdf\Output\Destination::INLINE);

$link->close();
?>