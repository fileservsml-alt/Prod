<?php
require_once "config.php";
require_once "vendor/autoload.php";
checkAuth();

if (!isset($_GET['carga']) || !is_numeric($_GET['carga'])) {
    die("Carga não especificada ou inválida.");
}

$cargaid = (int)$_GET['carga'];

// --- 1. Obter todos os lotes distintos usados nesta carga ---
$sql_lotes = "SELECT DISTINCT l.LoteID, l.Lote
              FROM tblmalotes m
              INNER JOIN tbllotes l ON m.Lote = l.LoteID
              WHERE m.Carga = ? AND m.Estado != 0
              ORDER BY l.Lote ASC";

$stmt = $link->prepare($sql_lotes);
$stmt->bind_param("i", $cargaid);
$stmt->execute();
$result_lotes = $stmt->get_result();

$lotes = [];
while ($row = $result_lotes->fetch_assoc()) {
    $lotes[] = $row;
}
$stmt->close();

if (empty($lotes)) {
    die("Nenhum lote encontrado para esta carga.");
}

// --- 2. Função para obter o ficheiro ativo mais recente de um tipo, para um lote ---
function obterFicheiroLote($link, $loteid, $tipo) {
    $sql = "SELECT CaminhoFicheiro, NomeFicheiro
            FROM tbllote_ficheiros
            WHERE LoteID = ? AND TipoFicheiro = ? AND Status = 1
            ORDER BY UploadedAt DESC
            LIMIT 1";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("is", $loteid, $tipo);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    return $row; // null se não encontrar
}

// --- 3. Construir o PDF final, importando páginas dos PDFs existentes ---
$tempDir = __DIR__ . '/tmp/mpdf';
if (!is_dir($tempDir)) {
    mkdir($tempDir, 0775, true);
}

$mpdf = new \Mpdf\Mpdf([
    'tempDir' => $tempDir,
]);

$avisos = []; // ficheiros em falta, para reportar no fim

foreach ($lotes as $lote) {
    $loteid = $lote['LoteID'];
    $loteNome = $lote['Lote'];

    // Gráfico
    $ficheiroGrafico = obterFicheiroLote($link, $loteid, 'grafico');
    if ($ficheiroGrafico && file_exists($ficheiroGrafico['CaminhoFicheiro'])) {
        importarPaginas($mpdf, $ficheiroGrafico['CaminhoFicheiro']);
    } else {
        $avisos[] = "Gráfico em falta para o Lote $loteNome";
    }

    // Tabela
    $ficheiroTabela = obterFicheiroLote($link, $loteid, 'tabela_temperaturas');
    if ($ficheiroTabela && file_exists($ficheiroTabela['CaminhoFicheiro'])) {
        importarPaginas($mpdf, $ficheiroTabela['CaminhoFicheiro']);
    } else {
        $avisos[] = "Tabela em falta para o Lote $loteNome";
    }
}

// --- Função auxiliar para importar todas as páginas de um PDF existente ---
function importarPaginas($mpdf, $caminhoPdf) {
    $pageCount = $mpdf->SetSourceFile($caminhoPdf);
    for ($i = 1; $i <= $pageCount; $i++) {
        $tplId = $mpdf->ImportPage($i);
        $size = $mpdf->getTemplateSize($tplId);
        $mpdf->AddPageByArray([
            'orientation' => $size['orientation'],
            'sheet-size' => [$size['width'], $size['height']],
        ]);
        $mpdf->UseTemplate($tplId);
    }
}

// --- Se houver ficheiros em falta, avisa mas continua com os que existem ---
if (!empty($avisos) && $mpdf->page == 0) {
    // Nenhum ficheiro foi encontrado de todo
    die("Não foi possível gerar o PDF: " . implode(', ', $avisos));
}

$mpdf->Output('Carga_' . $cargaid . '_Completa.pdf', \Mpdf\Output\Destination::INLINE);

$link->close();
?>