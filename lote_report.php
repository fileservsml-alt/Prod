<?php
require_once "config.php";
require_once "vendor/autoload.php"; // autoload do Composer (mPDF)
checkAuth();

if (!isset($_GET['loteid']) || !is_numeric($_GET['loteid'])) {
    die("ID do lote inválido ou não especificado");
}

$loteid = (int)$_GET['loteid'];

function calcularVolume($quant, $comp, $larg, $esp) {
    return $quant * $comp * $larg * $esp;
}

// Função para agrupar passaportes consecutivos mantendo a ordem original
function formatarPassaportes($passaportes) {
    if (count($passaportes) === 0) return '';
    if (count($passaportes) === 1) return $passaportes[0];

    sort($passaportes, SORT_NUMERIC);
    $resultado = [];
    $inicio = $passaportes[0];
    $anterior = $passaportes[0];

    for ($i = 1; $i < count($passaportes); $i++) {
        if ($passaportes[$i] == $anterior + 1) {
            $anterior = $passaportes[$i];
        } else {
            if ($inicio == $anterior) {
                $resultado[] = $inicio;
            } else {
                $resultado[] = "$inicio-$anterior";
            }
            $inicio = $passaportes[$i];
            $anterior = $passaportes[$i];
        }
    }

    if ($inicio == $anterior) {
        $resultado[] = $inicio;
    } else {
        $resultado[] = "$inicio-$anterior";
    }

    return implode(', ', $resultado);
}

try {
    // Obter informações básicas do lote
    $stmt = $link->prepare("SELECT Lote, Estufa, Data FROM tbllotes WHERE LoteID = ?");
    if (!$stmt) {
        throw new Exception("Erro ao preparar consulta: " . $link->error);
    }

    $stmt->bind_param("i", $loteid);
    $stmt->execute();
    $result_lote = $stmt->get_result();

    if ($result_lote->num_rows === 0) {
        die("Lote não encontrado");
    }

    $row_lote = $result_lote->fetch_assoc();
    $lote = htmlspecialchars($row_lote['Lote']);
    $estufa = htmlspecialchars($row_lote['Estufa']);
    $data = htmlspecialchars($row_lote['Data']);
    $data_saida = date('m-d', strtotime($data . ' +1 day'));
    $semana = date('W', strtotime($data));
    $ano = date('y', strtotime($data));

    // --- Consulta principal ordenada por passaporte ---
    $sql = "SELECT 
                m.Passaporte, 
                m.Partsize AS Madeira, 
                m.Travsize AS Travamentos, 
                m.Part_num, m.Part_length, m.Part_width, m.Part_thick,
                m.Trav_num, m.Trav_length, m.Trav_width, m.Trav_thick,
                IFNULL(NULLIF(m.Carga, 0), NULL) AS CargaID,
                c.Carga AS CargaRef, 
                cl.Codigo AS ClienteCodigo,
                m.Part_qual, m.Trav_qual
            FROM tblmalotes m
            LEFT JOIN tblcargas c ON m.Carga = c.CargasID AND m.Carga != 0
            LEFT JOIN tblclientes cl ON c.Cliente = cl.ClienteID 
            WHERE m.Lote = ?
            ORDER BY m.Passaporte";

    $stmt = $link->prepare($sql);
    if (!$stmt) {
        throw new Exception("Erro ao preparar consulta: " . $link->error);
    }

    $stmt->bind_param("i", $loteid);
    $stmt->execute();
    $result = $stmt->get_result();

    // Variáveis para agrupamento e totais
    $currentGroup = null;
    $groupPassaportes = [];
    $groupQtd = 0;
    $groupVolume = 0;
    $tot_m3_1qualidade = 0;
    $tot_m3_2qualidade = 0;
    $total_malotes = 0;
    $rows_html = '';

    // Função auxiliar para gerar o HTML de uma linha de grupo
    function gerarLinhaGrupo($groupPassaportes, $groupQtd, $groupVolume, $parts) {
        $passRange = formatarPassaportes($groupPassaportes);
        return '<tr>
            <td class="center">' . htmlspecialchars($passRange) . '</td>
            <td class="center">' . htmlspecialchars($groupQtd) . '</td>
            <td>' . htmlspecialchars($parts['madeira']) . '</td>
            <td>' . htmlspecialchars($parts['travamentos']) . '</td>
            <td class="center">' . number_format($groupVolume, 3) . '</td>
            <td class="center">' . htmlspecialchars($parts['cliente']) . '</td>
            <td>' . htmlspecialchars($parts['carga']) . '</td>
        </tr>';
    }

    // Processar cada linha do resultado
    while ($row = $result->fetch_assoc()) {
        $volumePartes = calcularVolume(
            $row['Part_num'],
            $row['Part_length'],
            $row['Part_width'],
            $row['Part_thick']
        ) / 1000000000;

        $volumeTravamentos = calcularVolume(
            $row['Trav_num'],
            $row['Trav_length'],
            $row['Trav_width'],
            $row['Trav_thick']
        ) / 1000000000;

        $totalVolume = $volumePartes + $volumeTravamentos;

        $qualidade = $row['Part_qual'];
        $cargaRef = (empty($row['CargaID'])) ? '' : $row['CargaRef'];
        $clienteCodigo = (empty($row['CargaID'])) ? '' : $row['ClienteCodigo'];
        $madeira = $row['Madeira'];
        $travamentos = ($row['Trav_num'] > 0) ? $row['Travamentos'] : '';

        $groupKey = $madeira . '|' . $travamentos . '|' . $clienteCodigo . '|' . $cargaRef . '|' . $qualidade;

        // Se mudou de grupo, fecha o grupo anterior
        if ($currentGroup !== null && $groupKey !== $currentGroup) {
            $rows_html .= gerarLinhaGrupo($groupPassaportes, $groupQtd, $groupVolume, $currentGroupParts);

            $groupPassaportes = [];
            $groupQtd = 0;
            $groupVolume = 0;
        }

        $currentGroup = $groupKey;
        $currentGroupParts = [
            'madeira' => $madeira,
            'travamentos' => $travamentos,
            'cliente' => $clienteCodigo,
            'carga' => $cargaRef
        ];

        $groupPassaportes[] = $row['Passaporte'];
        $groupQtd++;
        $groupVolume += $totalVolume;
        $total_malotes++;

        if ($qualidade == 1) {
            $tot_m3_1qualidade += $totalVolume;
        } else {
            $tot_m3_2qualidade += $totalVolume;
        }
    }

    // Fechar o último grupo
    if (!empty($groupPassaportes)) {
        $rows_html .= gerarLinhaGrupo($groupPassaportes, $groupQtd, $groupVolume, $currentGroupParts);
    }

    // Linha de total de malotes
    $rows_html .= '<tr class="total-row">
        <td class="right"><b>Total Malotes:</b></td>
        <td class="center"><b>' . $total_malotes . '</b></td>
        <td colspan="5"></td>
    </tr>';

    $totalGeral = $tot_m3_1qualidade + $tot_m3_2qualidade;

    // --- CSS ---
    $css = '
        body { font-family: DejaVuSansCondensed, sans-serif; font-size: 10pt; }
        .center { text-align: center; }
        .right { text-align: right; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #000; padding: 2px 4px; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .total-row td { border: none; }
        .totais table td { border: none; padding: 1px 4px; }
    ';

    // --- HTML principal ---
    $html = '
        <h2 style="text-align:center; margin-bottom:10px;">
            Lote ' . $lote . '/' . $estufa . ' de ' . $data . ' sai a ' . $data_saida . ' semana/ano ' . $semana . '/' . $ano . '
        </h2>

        <table>
            <thead>
                <tr>
                    <th style="width:17%;">Nº Passaportes</th>
                    <th style="width:8%;">Qtd.</th>
                    <th style="width:22%;">Madeira</th>
                    <th style="width:22%;">Travamentos</th>
                    <th style="width:8%;">M³</th>
                    <th style="width:8%;">CL</th>
                    <th style="width:15%;">Carga</th>
                </tr>
            </thead>
            <tbody>
                ' . $rows_html . '
            </tbody>
        </table>

        <div class="totais" style="margin-top:15px;">
            <table style="width:70mm; border-collapse:collapse;">
                <colgroup>
                    <col style="width:40%;">
                    <col style="width:35%;">
                    <col style="width:25%;">
                </colgroup>
                <tr>
                    <td><b>Total 1ª:</b></td>
                    <td class="center">' . number_format($tot_m3_1qualidade, 3) . '</td>
                    <td>m³</td>
                </tr>
                <tr>
                    <td><b>Total 2ª:</b></td>
                    <td class="center">' . number_format($tot_m3_2qualidade, 3) . '</td>
                    <td>m³</td>
                </tr>
                <tr>
                    <td><b>Total Geral:</b></td>
                    <td class="center">' . number_format($totalGeral, 3) . '</td>
                    <td>m³</td>
                </tr>
            </table>
        </div>
    ';

    // --- Gerar PDF ---
    $tempDir = __DIR__ . '/tmp/mpdf';
    if (!is_dir($tempDir)) {
        mkdir($tempDir, 0775, true);
    }

    // Estimativa simples de nº de linhas para decidir A5/A4 (mantendo a lógica original)
    $numLinhasEstimado = substr_count($rows_html, '<tr');

    if ($numLinhasEstimado > 15) { // ajusta este limiar conforme a experiência
        $mpdfOptions = [
            'format' => 'A4',
            'orientation' => 'P',
        ];
    } else {
        $mpdfOptions = [
            'format' => 'A4',
            'orientation' => 'P',
        ];
    }

    $mpdfOptions['tempDir'] = $tempDir;
    $mpdfOptions['margin_left'] = 10;
    $mpdfOptions['margin_right'] = 10;
    $mpdfOptions['margin_top'] = 23;
    $mpdfOptions['margin_bottom'] = 15;

    $mpdf = new \Mpdf\Mpdf($mpdfOptions);

    $logoPath = __DIR__ . '/img/SLamelasLogo.png';
    if (file_exists($logoPath)) {
        $mpdf->SetHTMLHeader('
            <div style="text-align:left;">
                <img src="' . $logoPath . '" style="width:300px;">
            </div>
        ');
    }

    $mpdf->SetHTMLFooter('
        <div style="text-align:center; font-size:8pt; font-style:italic;">
            Relatório gerado em ' . date('d/m/Y H:i:s') . ' | Página {PAGENO} de {nbpg}
        </div>
    ');

    $mpdf->WriteHTML($css, \Mpdf\HTMLParserMode::HEADER_CSS);
    $mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);

    $mpdf->Output("Lote_$lote-$estufa.pdf", \Mpdf\Output\Destination::INLINE);

} catch (Exception $e) {
    die("Erro ao gerar relatório: " . $e->getMessage());
}
?>