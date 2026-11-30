<?php
require_once __DIR__ . '/config.php';
require_once "config.php";

// Verificar autenticação
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}

$loteid = isset($_POST['loteid']) ? intval($_POST['loteid']) : 0;
$ficheiros_selecionados = isset($_POST['ficheiros']) ? $_POST['ficheiros'] : [];

if ($loteid == 0 || empty($ficheiros_selecionados)) {
    die("Nenhum ficheiro selecionado.");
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
$ficheiros = [];
while ($row = mysqli_fetch_assoc($result_files)) {
    $ficheiros[] = $row;
}
mysqli_stmt_close($stmt);

if (empty($ficheiros)) {
    die("Ficheiros selecionados não encontrados ou desativados.");
}

// Função para obter os tipos de ficheiros
function getTiposFicheiro() {
    return [
        'grafico' => 'Gráficos',
        'tabela_temperaturas' => 'Tabelas de Temperaturas',
        'relatorio' => 'Relatórios',
        'ficha_tecnica' => 'Fichas Técnicas',
        'certificado' => 'Certificados',
        'outro' => 'Outros'
    ];
}

$tipos = getTiposFicheiro();

// Função para verificar se é imagem
function isImage($extensao) {
    $image_extensions = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'];
    return in_array(strtolower($extensao), $image_extensions);
}

// Função para verificar se é PDF
function isPDF($extensao) {
    return strtolower($extensao) === 'pdf';
}

?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatório do Lote <?= htmlspecialchars($lote['Lote']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                background: white !important;
                padding: 0 !important;
            }
            .container {
                max-width: 100% !important;
                padding: 20px !important;
            }
            .page-break {
                page-break-before: always;
            }
            .file-section {
                page-break-inside: avoid;
            }
            .file-image {
                max-width: 100% !important;
                height: auto !important;
            }
            .file-content {
                max-width: 100% !important;
                height: auto !important;
            }
        }
        
        body {
            background: #f4f6f9;
            padding: 20px;
        }
        .container {
            max-width: 1100px;
            margin: 0 auto;
        }
        .report-header {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .report-header h1 {
            color: #333;
            margin: 0;
        }
        .report-header .subtitle {
            color: #6c757d;
            margin-top: 5px;
        }
        .file-section {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            overflow: hidden;
            page-break-inside: avoid;
        }
        .file-section .section-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .file-section .section-body {
            padding: 20px;
        }
        .file-section .file-info {
            background: #f8f9fa;
            padding: 10px 15px;
            border-radius: 5px;
            margin-bottom: 15px;
        }
        .file-section .file-info h6 {
            margin: 0;
        }
        .file-section .file-content {
            max-width: 100%;
            max-height: 800px;
            object-fit: contain;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            padding: 10px;
            background: #f8f9fa;
        }
        .file-section .file-content img,
        .file-section .file-content embed {
            max-width: 100%;
            max-height: 700px;
        }
        .badge-tipo {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        .badge-grafico { background: #e3f2fd; color: #0d47a1; }
        .badge-tabela_temperaturas { background: #f3e5f5; color: #4a148c; }
        .badge-relatorio { background: #e8f5e9; color: #1b5e20; }
        .badge-ficha_tecnica { background: #fff3e0; color: #e65100; }
        .badge-certificado { background: #fce4ec; color: #880e4f; }
        .badge-outro { background: #eceff1; color: #263238; }
        
        .btn-print {
            padding: 10px 30px;
            font-size: 16px;
        }
        
        .footer {
            text-align: center;
            padding: 20px;
            color: #6c757d;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Botões de impressão - não aparecem na impressão -->
        <div class="no-print mb-3">
            <button onclick="window.print()" class="btn btn-primary btn-print">
                <i class="fas fa-print"></i> Imprimir / Salvar PDF
            </button>
            <a href="lote_report_select.php?loteid=<?= $loteid ?>" class="btn btn-secondary btn-print">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>

        <!-- Cabeçalho do Relatório -->
        <div class="report-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1><i class="fas fa-clipboard-list"></i> Relatório do Lote</h1>
                    <div class="subtitle">
                        <strong>Lote:</strong> <?= htmlspecialchars($lote['Lote']) ?> &nbsp;|&nbsp;
                        <strong>Estufa:</strong> <?= htmlspecialchars($lote['Estufa']) ?> &nbsp;|&nbsp;
                        <strong>Data:</strong> <?= date('d/m/Y', strtotime($lote['Data'])) ?>
                    </div>
                </div>
                <div class="col-md-4 text-md-end">
                    <div class="subtitle">
                        <strong>Ficheiros:</strong> <?= count($ficheiros) ?>
                        <br>
                        <strong>Data de impressão:</strong> <?= date('d/m/Y H:i') ?>
                    </div>
                </div>
            </div>
            <hr>
            <div class="row">
                <div class="col-md-12">
                    <span class="text-muted">Sumário:</span>
                    <?php 
                    $tipos_count = [];
                    foreach ($ficheiros as $f) {
                        $tipo = $f['TipoFicheiro'];
                        $tipos_count[$tipo] = ($tipos_count[$tipo] ?? 0) + 1;
                    }
                    foreach ($tipos_count as $tipo => $count): 
                        $tipo_label = $tipos[$tipo] ?? ucfirst($tipo);
                        $badge_class = 'badge-' . $tipo;
                    ?>
                        <span class="badge-tipo <?= $badge_class ?> ms-2">
                            <?= $count ?> <?= $tipo_label ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Conteúdo dos Ficheiros -->
        <?php 
        $total = count($ficheiros);
        $current = 0;
        foreach ($ficheiros as $ficheiro): 
            $current++;
            $tipo_label = $tipos[$ficheiro['TipoFicheiro']] ?? ucfirst($ficheiro['TipoFicheiro']);
            $badge_class = 'badge-' . $ficheiro['TipoFicheiro'];
            $caminho = $ficheiro['CaminhoFicheiro'];
            $extensao = strtolower($ficheiro['Extensao']);
            $is_image = isImage($extensao);
            $is_pdf = isPDF($extensao);
        ?>
            <div class="file-section <?= $current < $total ? 'page-break' : '' ?>">
                <div class="section-header">
                    <div>
                        <h5 class="mb-0">
                            <i class="fas fa-file"></i>
                            <?= htmlspecialchars($ficheiro['NomeFicheiro']) ?>
                        </h5>
                    </div>
                    <div>
                        <span class="badge-tipo <?= $badge_class ?>">
                            <?= htmlspecialchars($tipo_label) ?>
                        </span>
                        <?php if (!empty($ficheiro['Descricao'])): ?>
                            <span class="badge bg-secondary"><?= htmlspecialchars($ficheiro['Descricao']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="section-body">
                    <div class="file-info">
                        <div class="row">
                            <div class="col-md-6">
                                <strong>Tipo:</strong> <?= htmlspecialchars($tipo_label) ?>
                            </div>
                            <div class="col-md-6">
                                <strong>Ficheiro:</strong> <?= htmlspecialchars($ficheiro['NomeFicheiro']) ?>
                            </div>
                            <?php if (!empty($ficheiro['Descricao'])): ?>
                                <div class="col-md-12 mt-1">
                                    <strong>Descrição:</strong> <?= htmlspecialchars($ficheiro['Descricao']) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (file_exists($caminho)): ?>
                        <div class="file-content">
                            <?php if ($is_image): ?>
                                <img src="<?= htmlspecialchars($caminho) ?>" alt="<?= htmlspecialchars($ficheiro['NomeFicheiro']) ?>" 
                                     class="img-fluid">
                            <?php elseif ($is_pdf): ?>
                                <embed src="<?= htmlspecialchars($caminho) ?>" type="application/pdf" 
                                       width="100%" height="600px">
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-file fa-3x text-muted"></i>
                                    <p class="mt-3">
                                        <a href="<?= htmlspecialchars($caminho) ?>" target="_blank" class="btn btn-primary">
                                            <i class="fas fa-download"></i> Abrir Ficheiro
                                        </a>
                                    </p>
                                    <p class="text-muted small">
                                        <i class="fas fa-info-circle"></i> 
                                        Este tipo de ficheiro (<?= strtoupper($extensao) ?>) não pode ser visualizado diretamente.
                                        Clique no botão para abrir ou descarregar.
                                    </p>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i> 
                            Ficheiro não encontrado no servidor.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="footer no-print">
            <p>Relatório gerado automaticamente em <?= date('d/m/Y H:i:s') ?></p>
        </div>
    </div>

    <script>
        // Auto-print quando a página carregar (opcional)
        window.onload = function() {
            // Se quiser que imprima automaticamente, descomente a linha abaixo:
            // setTimeout(function() { window.print(); }, 1000);
        };

        // Fechar a janela após imprimir (opcional)
        window.onafterprint = function() {
            // Descomente se quiser fechar após imprimir:
            // window.close();
        };
    </script>
</body>
</html>