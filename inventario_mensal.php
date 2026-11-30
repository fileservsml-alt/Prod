<?php
require_once "vendor/autoload.php"; // autoload do Composer (mPDF)
require_once "config.php";
checkAuth();

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["inventory_date"])) {
    $inventory_date = $_POST["inventory_date"];

    try {
        global $link;

        $query = "SELECT 
            Partsize AS partsize,
            IFNULL(Travsize, '') AS travsize, 
            COUNT(*) AS qty,
            SUM(
                (Part_num * Part_length * Part_width * Part_thick) + 
                IFNULL((Trav_num * Trav_length * Trav_width * Trav_thick), 0)
            ) AS total_cubic
        FROM tblmalotes m
        WHERE 
            estado <> 0
            AND DATE(created_at) <= ?
            AND (
                shipped_at IS NULL 
                OR DATE(shipped_at) > ?
            )
        GROUP BY 
            Partsize, 
            Travsize
        ORDER BY 
            Part_length, Part_width, Part_thick, Part_num, Part_qual,
            Trav_length, Trav_width, Trav_thick, Trav_num, Trav_qual";

        $stmt = $link->prepare($query);
        $stmt->bind_param("ss", $inventory_date, $inventory_date);
        $stmt->execute();
        $result = $stmt->get_result();
        $grouped_data = $result->fetch_all(MYSQLI_ASSOC);

        error_log("Inventário para data {$inventory_date}: " . count($grouped_data) . " registros encontrados");

        if (empty($grouped_data)) {
            die("Nenhum malote encontrado para a data selecionada.");
        }

        // --- Construir o corpo da tabela ---
        $total_malotes = 0;
        $cubico_total = 0;
        $rows_html = '';

        foreach ($grouped_data as $data) {
            $rows_html .= '<tr>
                <td class="center">' . htmlspecialchars($data['qty']) . '</td>
                <td class="center">' . htmlspecialchars($data['partsize']) . '</td>
                <td class="center">' . htmlspecialchars($data['travsize']) . '</td>
                <td class="center">' . round($data['total_cubic'] / 1000000000, 3) . '</td>
            </tr>';

            $total_malotes += $data['qty'];
            $cubico_total += $data['total_cubic'];
        }

        $rows_html .= '<tr class="total-row">
            <td class="center"><b>' . $total_malotes . '</b></td>
            <td colspan="2"></td>
            <td class="center"><b>' . round($cubico_total / 1000000000, 3) . 'm³</b></td>
        </tr>';

        // --- CSS ---
        $css = '
            body { font-family: DejaVuSansCondensed, sans-serif; font-size: 10pt; }
            .center { text-align: center; }
            table { width: 70%; margin: 0 auto; border-collapse: collapse; }
            th, td { border: 1px solid #000; padding: 2px 4px; }
            thead { display: table-header-group; } /* repete em cada página */
            tr { page-break-inside: avoid; }
            .total-row { background-color: #f0f0f0; }
        ';

        // --- HTML principal ---
        $html = '
            <table>
                <thead>
                    <tr>
                        <th style="width: 10%;">Qtd.</th>
                        <th style="width: 35%;">Madeira</th>
                        <th style="width: 35%;">Travamentos</th>
                        <th style="width: 20%;">Cúbico (m³)</th>
                    </tr>
                </thead>
                <tbody>
                    ' . $rows_html . '
                </tbody>
            </table>
        ';

        // --- Criar PDF ---
        $tempDir = __DIR__ . '/tmp/mpdf';
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $mpdf = new \Mpdf\Mpdf([
            'format' => 'A4',
            'tempDir' => $tempDir,
            'margin_top' => 35,
            'margin_bottom' => 15,
            'margin_left' => 15,
            'margin_right' => 15,
        ]);

        // Cabeçalho repetido em todas as páginas (logo + título)
        $logoPath = __DIR__ . '/img/SLamelasLogo.png';
        $mpdf->SetHTMLHeader('
            <div style="text-align:left;">
                <img src="' . $logoPath . '" style="width:350px;">
            </div>
            <div style="text-align:center; margin-top:5px;">
                <b style="font-size:12pt;">Inventário de Malotes</b><br>
                <span style="font-size:10pt;">Data do Inventário: ' . date('d/m/Y', strtotime($inventory_date)) . '</span>
            </div>
        ');

        // Rodapé repetido em todas as páginas
        $mpdf->SetHTMLFooter('
            <div style="text-align:center; font-size:8pt; font-style:italic;">
                Relatório gerado em ' . date('d/m/Y H:i:s') . ' | Página {PAGENO} de {nbpg}
            </div>
        ');

        $mpdf->WriteHTML($css, \Mpdf\HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);

        $mpdf->Output('Inventario_Malotes_' . $inventory_date . '.pdf', \Mpdf\Output\Destination::INLINE);

    } catch (Exception $e) {
        die("Erro ao gerar relatório: " . $e->getMessage());
    }
} else {
    // Formulário HTML — mantém-se exatamente igual ao que já tinhas
    ?>
    <!DOCTYPE html>
    <html lang="pt">
    <head>
        <?php include 'header.php'; ?>
        <title>Inventário de Malotes</title>
    </head>
    <body>
        <?php include "menu.php"; ?>
        <div class="container-fluid mt-4">
            <div class="row">
                <div class="col-md-6 offset-md-3">
                    <div class="card">
                        <div class="card-header bg-primary text-white">
                            <h4 class="mb-0">
                                <i class="fas fa-boxes"></i> Inventário de Malotes
                            </h4>
                        </div>
                        <div class="card-body">
                            <form method="post" action="" target="_blank" id="reportForm">
                                <div class="mb-3">
                                    <label for="inventory_date" class="form-label fw-bold">
                                        <i class="fas fa-calendar-alt"></i> Data do Inventário:
                                    </label>
                                    <input type="date" 
                                           class="form-control" 
                                           id="inventory_date" 
                                           name="inventory_date" 
                                           required 
                                           value="<?= date('Y-m-d') ?>" 
                                           max="<?= date('Y-m-d') ?>">
                                    <div class="form-text">
                                        Selecione a data para a qual deseja gerar o inventário.
                                    </div>
                                </div>
                                <div class="d-grid gap-2">
                                    <button type="submit" class="btn btn-primary" id="generateBtn">
                                        <i class="fas fa-file-pdf"></i> 
                                        <span id="btnText">Gerar Relatório PDF</span>
                                        <span id="btnLoading" class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                                    </button>
                                </div>
                            </form>
                        </div>
                        <div class="card-footer text-muted">
                            <small>
                                <i class="fas fa-info-circle"></i> 
                                O relatório será aberto em uma nova aba.
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <script>
        document.getElementById('reportForm').addEventListener('submit', function(e) {
            var btn = document.getElementById('generateBtn');
            var btnText = document.getElementById('btnText');
            var btnLoading = document.getElementById('btnLoading');
            btnText.classList.add('d-none');
            btnLoading.classList.remove('d-none');
            btn.disabled = true;
            setTimeout(function() {
                btnText.classList.remove('d-none');
                btnLoading.classList.add('d-none');
                btn.disabled = false;
            }, 3000);
        });
        </script>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    </body>
    </html>
    <?php
}
?>