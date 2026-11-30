<?php
// Iniciar buffer de saída
ob_start();

// Desativar debug em produção
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/config.php';
require_once "config.php";
require_once "reports/tfpdf.php";

// Carregar o autoload do FPDI
require_once "reports/fpdi/autoload.php";

// Usar a classe correta
use setasign\Fpdi\Fpdi;

checkAuth();

// Limpar qualquer output
ob_clean();

// Verificar se os parâmetros foram recebidos
$loteid = isset($_POST['loteid']) ? intval($_POST['loteid']) : 0;
$ficheiros_selecionados = isset($_POST['ficheiros']) ? $_POST['ficheiros'] : [];

// Verificar se é para gerar o PDF
if (!isset($_POST['gerar_pdf'])) {
    header("Location: lote_report_select.php?loteid=" . $loteid);
    exit;
}

if ($loteid == 0) {
    die("Lote não especificado.");
}

// Buscar informações do lote
$sql = "SELECT LoteID, Lote, Estufa, Data FROM tbllotes WHERE LoteID = ?";
$stmt = mysqli_prepare($link, $sql);
mysqli_stmt_bind_param($stmt, "i", $loteid);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$lote = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$lote) {
    die("Lote não encontrado.");
}

// Buscar ficheiros selecionados
$ficheiros = [];
if (!empty($ficheiros_selecionados)) {
    if (!is_array($ficheiros_selecionados)) {
        $ficheiros_selecionados = explode(',', $ficheiros_selecionados);
    }
    
    $ficheiros_selecionados = array_map('intval', $ficheiros_selecionados);
    $placeholders = implode(',', array_fill(0, count($ficheiros_selecionados), '?'));
    
    $sql_files = "SELECT FicheiroID, TipoFicheiro, NomeFicheiro, CaminhoFicheiro, Descricao, Extensao 
                  FROM tbllote_ficheiros 
                  WHERE FicheiroID IN ($placeholders) AND Status = 1
                  ORDER BY TipoFicheiro, UploadedAt DESC";
    $stmt = mysqli_prepare($link, $sql_files);
    $types = str_repeat('i', count($ficheiros_selecionados));
    mysqli_stmt_bind_param($stmt, $types, ...$ficheiros_selecionados);
    mysqli_stmt_execute($stmt);
    $result_files = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result_files)) {
        $ficheiros[] = $row;
    }
    mysqli_stmt_close($stmt);
}

// Função para calcular volume
function calcularVolume($quant, $comp, $larg, $esp) {
    return $quant * $comp * $larg * $esp;
}

// Função para agrupar passaportes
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

// Função auxiliar para formatar tamanho de ficheiro
function formatFileSize($bytes) {
    if ($bytes == 0) return '0 B';
    $k = 1024;
    $sizes = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes) / log($k));
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}

// Calcular altura total
function calcularAlturaTotal($link, $loteid) {
    $alturaTotal = 75;
    $alturaPorLinha = 6;
    
    $sql_count = "SELECT COUNT(*) as total FROM tblmalotes WHERE Lote = '$loteid'";
    $result_count = $link->query($sql_count);
    $row_count = $result_count->fetch_assoc();
    
    $alturaTotal += $row_count['total'] * $alturaPorLinha;
    $alturaTotal += 40;
    
    return $alturaTotal;
}

// Função para verificar se é imagem
function isImage($extensao) {
    $image_extensions = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'];
    return in_array(strtolower($extensao), $image_extensions);
}

// Função para verificar se é PDF
function isPDF($extensao) {
    return strtolower($extensao) === 'pdf';
}

// Função para obter os tipos de ficheiros
function getTiposFicheiro() {
    return [
        'grafico' => 'Gráficos',
        'tabela_temperaturas' => 'Tabelas de Temperaturas'
    ];
}

$tipos = getTiposFicheiro();

// Classe extendida para suportar importação de PDF e tFPDF
class PDF_Merge extends Fpdi {
    function Header() {
        // Cabeçalho vazio para não aparecer
    }
    
    function Footer() {
        // Rodapé vazio para não aparecer
    }
}

try {
    $alturaMaximaA4 = 270;

    // Usar A4 para incluir os ficheiros (mais espaço)
    $pdf = new PDF_Merge('P', 'mm', 'A4');

    // Configurar PDF - Adicionar fontes
    $pdf->AddFont('DejaVu', '', 'DejaVuSansCondensed.ttf', true);
    $pdf->AddFont('DejaVu', 'B', 'DejaVuSansCondensed-Bold.ttf', true);
    
    // ============================================
    // PÁGINA 1: RELATÓRIO DO LOTE
    // ============================================
    $pdf->AddPage();

    // Cabeçalho com logo
    if (file_exists("img/SLamelasLogo.png")) {
        $pdf->Image("img/SLamelasLogo.png", 10, 10, 100);
    }
    $pdf->Ln(15);

    // Título do relatório
    $pdf->SetFont('DejaVu', 'B', 14);
    $lote_num = htmlspecialchars($lote['Lote']);
    $estufa_num = htmlspecialchars($lote['Estufa']);
    $data_lote = htmlspecialchars($lote['Data']);
    $data_saida = date('m-d', strtotime($data_lote . ' +1 day'));
    $semana = date('W', strtotime($data_lote));
    $ano = date('y', strtotime($data_lote));
    
    $pdf->Cell(0, 10, "RELATÓRIO DO LOTE", 0, 1, 'C');
    $pdf->SetFont('DejaVu', '', 12);
    $pdf->Cell(0, 8, "Lote $lote_num/$estufa_num de $data_lote sai a $data_saida semana/ano $semana/$ano", 0, 1, 'C');
    $pdf->Ln(5);

    // Cabeçalho da tabela
    $pdf->SetFont('DejaVu', 'B', 10);
    $headers = ['Nº Passaportes', 'Qtd.', 'Madeira', 'Travamentos', 'M³', 'CL', 'Carga'];
    $widths = [35, 15, 40, 40, 15, 15, 30];
    
    for ($i = 0; $i < count($headers); $i++) {
        $pdf->Cell($widths[$i], 7, $headers[$i], 1, 0, 'C');
    }
    $pdf->Ln();
    $pdf->SetFont('DejaVu', '', 10);

    // Consulta principal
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
    $stmt->bind_param("i", $loteid);
    $stmt->execute();
    $result = $stmt->get_result();

    // Variáveis para agrupamento
    $currentGroup = null;
    $groupPassaportes = [];
    $groupQtd = 0;
    $groupVolume = 0;
    $tot_m3_1qualidade = 0;
    $tot_m3_2qualidade = 0;
    $total_malotes = 0;

    // Processar cada linha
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
        
        if ($currentGroup !== null && $groupKey !== $currentGroup) {
            if ($pdf->GetY() > ($alturaMaximaA4 - 20)) {
                $pdf->AddPage();
                $pdf->SetFont('DejaVu', 'B', 10);
                for ($i = 0; $i < count($headers); $i++) {
                    $pdf->Cell($widths[$i], 7, $headers[$i], 1, 0, 'C');
                }
                $pdf->Ln();
                $pdf->SetFont('DejaVu', '', 10);
            }
            
            $passRange = formatarPassaportes($groupPassaportes);
            
            $pdf->Cell($widths[0], 6, $passRange, 1, 0, 'C');
            $pdf->Cell($widths[1], 6, $groupQtd, 1, 0, 'C');
            $pdf->Cell($widths[2], 6, $currentGroupParts['madeira'], 1);
            $pdf->Cell($widths[3], 6, $currentGroupParts['travamentos'], 1);
            $pdf->Cell($widths[4], 6, number_format($groupVolume, 3), 1, 0, 'C');
            $pdf->Cell($widths[5], 6, $currentGroupParts['cliente'], 1);
            $pdf->Cell($widths[6], 6, $currentGroupParts['carga'], 1);
            $pdf->Ln();
            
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

    // Imprimir último grupo
    if (!empty($groupPassaportes)) {
        if ($pdf->GetY() > ($alturaMaximaA4 - 20)) {
            $pdf->AddPage();
            $pdf->SetFont('DejaVu', 'B', 10);
            for ($i = 0; $i < count($headers); $i++) {
                $pdf->Cell($widths[$i], 7, $headers[$i], 1, 0, 'C');
            }
            $pdf->Ln();
            $pdf->SetFont('DejaVu', '', 10);
        }
        
        $passRange = formatarPassaportes($groupPassaportes);
        
        $pdf->Cell($widths[0], 6, $passRange, 1, 0, 'C');
        $pdf->Cell($widths[1], 6, $groupQtd, 1, 0, 'C');
        $pdf->Cell($widths[2], 6, $currentGroupParts['madeira'], 1);
        $pdf->Cell($widths[3], 6, $currentGroupParts['travamentos'], 1);
        $pdf->Cell($widths[4], 6, number_format($groupVolume, 3), 1, 0, 'C');
        $pdf->Cell($widths[5], 6, $currentGroupParts['cliente'], 1);
        $pdf->Cell($widths[6], 6, $currentGroupParts['carga'], 1);
        $pdf->Ln();
    }

    // Totais
    $pdf->SetFont('DejaVu', 'B', 10);
    $pdf->Cell($widths[0], 6, 'Total Malotes:', 0, 0, 'R');
    $pdf->Cell($widths[1], 6, $total_malotes, 1, 0, 'C');
    $pdf->Cell($widths[2], 6, '', 0);
    $pdf->Cell($widths[3], 6, '', 0);
    $pdf->Cell($widths[4], 6, '', 0);
    $pdf->Cell($widths[5], 6, '', 0);
    $pdf->Cell($widths[6], 6, '', 0);
    $pdf->Ln();

    $pdf->Ln(5);
    
    $pdf->SetFont('DejaVu', 'B', 10);
    $pdf->Cell(35, 7, "Total 1ª:", 0, 0, 'R');
    $pdf->SetFont('DejaVu', '', 10);
    $pdf->Cell(15, 7, number_format($tot_m3_1qualidade, 3), 0, 0, 'C');
    $pdf->Cell(35, 7, "m³", 0, 1, 'L');

    $pdf->SetFont('DejaVu', 'B', 10);
    $pdf->Cell(35, 7, "Total 2ª:", 0, 0, 'R');
    $pdf->SetFont('DejaVu', '', 10);
    $pdf->Cell(15, 7, number_format($tot_m3_2qualidade, 3), 0, 0, 'C');
    $pdf->Cell(35, 7, "m³", 0, 1, 'L');

    $pdf->SetFont('DejaVu', 'B', 10);
    $pdf->Cell(35, 7, "Total Geral:", 0, 0, 'R');
    $pdf->SetFont('DejaVu', '', 10);
    $pdf->Cell(15, 7, number_format($tot_m3_1qualidade + $tot_m3_2qualidade, 3), 0, 0, 'C');
    $pdf->Cell(35, 7, "m³", 0, 1, 'L');

    // ============================================
    // PÁGINAS ADICIONAIS: FICHEIROS DO LOTE
    // Cada ficheiro numa página separada, sem cabeçalhos
    // ============================================
    if (!empty($ficheiros)) {
        foreach ($ficheiros as $ficheiro) {
            $caminho = $ficheiro['CaminhoFicheiro'];
            $extensao = strtolower($ficheiro['Extensao'] ?? pathinfo($caminho, PATHINFO_EXTENSION));
            
            if (!file_exists($caminho)) {
                continue;
            }
            
            if (isPDF($extensao)) {
                // IMPORTAR PÁGINAS DO PDF
                try {
                    // Adicionar página para este ficheiro
                    $pdf->AddPage();
                    
                    // Contar páginas do PDF
                    $pageCount = $pdf->setSourceFile($caminho);
                    
                    // Importar cada página
                    for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                        if ($pageNo > 1) {
                            $pdf->AddPage();
                        }
                        
                        // Importar a página
                        $templateId = $pdf->importPage($pageNo);
                        
                        // Obter dimensões da página importada
                        $size = $pdf->getTemplateSize($templateId);
                        
                        // Calcular para caber na página A4 (210 x 297 mm)
                        $largura_maxima = 200;
                        $altura_maxima = 285;
                        
                        $proporcao_largura = $largura_maxima / $size['width'];
                        $proporcao_altura = $altura_maxima / $size['height'];
                        $proporcao = min($proporcao_largura, $proporcao_altura);
                        
                        $nova_largura = $size['width'] * $proporcao;
                        $nova_altura = $size['height'] * $proporcao;
                        
                        // Centralizar na página
                        $x = (210 - $nova_largura) / 2;
                        $y = (297 - $nova_altura) / 2;
                        
                        // Adicionar a página importada
                        $pdf->useTemplate($templateId, $x, $y, $nova_largura, $nova_altura);
                    }
                    
                } catch (Exception $e) {
                    // Se houver erro, adicionar página com mensagem
                    $pdf->AddPage();
                    $pdf->SetFont('DejaVu', '', 12);
                    $pdf->SetTextColor(255, 0, 0);
                    $pdf->Cell(0, 10, 'Erro ao importar PDF: ' . $e->getMessage(), 0, 1, 'C');
                    $pdf->SetTextColor(0, 0, 0);
                    $pdf->SetFont('DejaVu', '', 10);
                    $pdf->Cell(0, 8, 'Ficheiro: ' . $ficheiro['NomeFicheiro'], 0, 1, 'C');
                }
                
            } elseif (isImage($extensao)) {
                // Adicionar imagem em página separada
                $pdf->AddPage();
                
                try {
                    // Calcular dimensões para caber na página
                    $image_info = getimagesize($caminho);
                    if ($image_info) {
                        $largura_maxima = 190;
                        $altura_maxima = 275;
                        
                        $proporcao_largura = $largura_maxima / $image_info[0];
                        $proporcao_altura = $altura_maxima / $image_info[1];
                        $proporcao = min($proporcao_largura, $proporcao_altura);
                        
                        $nova_largura = $image_info[0] * $proporcao;
                        $nova_altura = $image_info[1] * $proporcao;
                        
                        $x = (210 - $nova_largura) / 2;
                        $y = (297 - $nova_altura) / 2;
                        
                        $pdf->Image($caminho, $x, $y, $nova_largura, $nova_altura);
                    }
                } catch (Exception $e) {
                    $pdf->SetFont('DejaVu', '', 12);
                    $pdf->SetTextColor(255, 0, 0);
                    $pdf->Cell(0, 10, 'Erro ao carregar imagem: ' . $e->getMessage(), 0, 1, 'C');
                    $pdf->SetTextColor(0, 0, 0);
                }
            } else {
                // Outros tipos de ficheiro - página com informação
                $pdf->AddPage();
                $pdf->SetFont('DejaVu', 'B', 14);
                $pdf->Cell(0, 10, 'Ficheiro: ' . $ficheiro['NomeFicheiro'], 0, 1, 'C');
                $pdf->Ln(10);
                $pdf->SetFont('DejaVu', '', 12);
                $pdf->Cell(0, 8, 'Tipo de ficheiro: ' . strtoupper($extensao), 0, 1, 'C');
                $pdf->Cell(0, 8, 'Tamanho: ' . formatFileSize(filesize($caminho)), 0, 1, 'C');
                if (!empty($ficheiro['Descricao'])) {
                    $pdf->Cell(0, 8, 'Descrição: ' . $ficheiro['Descricao'], 0, 1, 'C');
                }
                $pdf->Ln(10);
                $pdf->SetFont('DejaVu', '', 10);
                $pdf->SetTextColor(0, 0, 255);
                $pdf->Cell(0, 8, 'Este tipo de ficheiro não pode ser visualizado diretamente no PDF.', 0, 1, 'C');
                $pdf->SetTextColor(0, 0, 0);
            }
        }
    }

    // Limpar buffer antes de enviar o PDF
    ob_clean();
    
    // Saída do PDF
    $pdf->Output('I', "Lote_$lote_num-$estufa_num_Completo.pdf");
    
} catch (Exception $e) {
    // Limpar buffer antes de mostrar erro
    ob_clean();
    die("Erro ao gerar relatório: " . $e->getMessage());
}
?>