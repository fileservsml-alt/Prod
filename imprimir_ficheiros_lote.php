<?php
require_once "config.php";
checkAuth();

// ============================================
// IMPRIMIR FICHEIROS DO LOTE POR TIPO
// ============================================

$loteid = isset($_GET['loteid']) ? intval($_GET['loteid']) : 0;
$tipo = isset($_GET['tipo']) ? $_GET['tipo'] : '';

if ($loteid <= 0 || empty($tipo)) {
    die('Parâmetros inválidos.');
}

// Buscar informações do lote
$sql_lote = "SELECT Lote, Estufa, Data FROM tbllotes WHERE LoteID = ?";
$stmt_lote = mysqli_prepare($link, $sql_lote);
mysqli_stmt_bind_param($stmt_lote, "i", $loteid);
mysqli_stmt_execute($stmt_lote);
$result_lote = mysqli_stmt_get_result($stmt_lote);
$lote_info = mysqli_fetch_assoc($result_lote);
mysqli_stmt_close($stmt_lote);

if (!$lote_info) {
    die('Lote não encontrado.');
}

// Buscar ficheiros do tipo especificado
$sql_ficheiros = "SELECT FicheiroID, TipoFicheiro, NomeFicheiro, CaminhoFicheiro, Tamanho, Extensao, Descricao, 
                         UploadedBy, UploadedAt
                  FROM tbllote_ficheiros 
                  WHERE LoteID = ? AND TipoFicheiro = ? AND Status = 1
                  ORDER BY UploadedAt ASC";

$stmt_ficheiros = mysqli_prepare($link, $sql_ficheiros);
mysqli_stmt_bind_param($stmt_ficheiros, "is", $loteid, $tipo);
mysqli_stmt_execute($stmt_ficheiros);
$result_ficheiros = mysqli_stmt_get_result($stmt_ficheiros);

$ficheiros = [];
while ($row = mysqli_fetch_assoc($result_ficheiros)) {
    $ficheiros[] = $row;
}
mysqli_stmt_close($stmt_ficheiros);

// Definir título conforme o tipo
$titulo = '';
if ($tipo == 'grafico') {
    $titulo = 'Gráficos';
} elseif ($tipo == 'tabela_temperaturas') {
    $titulo = 'Tabelas de Temperaturas';
} else {
    $titulo = 'Documentos';
}

?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Imprimir <?= $titulo ?> - Lote <?= htmlspecialchars($lote_info['Lote']) ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f8f9fa;
            padding: 20px;
        }
        .container {
            max-width: 1100px;
            margin: 0 auto;
        }
        .header {
            background: white;
            padding: 20px 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }
        .header h1 {
            font-size: 24px;
            color: #2c3e50;
        }
        .header .info {
            color: #7f8c8d;
            font-size: 14px;
        }
        .header .info strong {
            color: #2c3e50;
        }
        .btn-print {
            background: #3498db;
            color: white;
            border: none;
            padding: 10px 25px;
            border-radius: 5px;
            font-size: 16px;
            cursor: pointer;
            transition: background 0.3s;
        }
        .btn-print:hover {
            background: #2980b9;
        }
        .btn-print i {
            margin-right: 8px;
        }
        .ficheiro-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            overflow: hidden;
            page-break-after: always;
        }
        .ficheiro-card:last-child {
            page-break-after: avoid;
        }
        .ficheiro-header {
            padding: 15px 20px;
            background: #f8f9fa;
            border-bottom: 2px solid #e9ecef;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }
        .ficheiro-header .nome {
            font-weight: 600;
            font-size: 16px;
            color: #2c3e50;
        }
        .ficheiro-header .meta {
            font-size: 13px;
            color: #7f8c8d;
        }
        .ficheiro-header .meta span {
            margin-left: 15px;
        }
        .ficheiro-body {
            padding: 20px;
            min-height: 200px;
            display: flex;
            justify-content: center;
            align-items: center;
            background: #fafafa;
        }
        .ficheiro-body img {
            max-width: 100%;
            max-height: 700px;
            object-fit: contain;
            border-radius: 5px;
        }
        .ficheiro-body .pdf-container {
            width: 100%;
            min-height: 600px;
        }
        .ficheiro-body .pdf-container iframe,
        .ficheiro-body .pdf-container embed {
            width: 100%;
            height: 700px;
            border: none;
            border-radius: 5px;
        }
        .ficheiro-body .no-preview {
            color: #7f8c8d;
            text-align: center;
            padding: 50px;
        }
        .ficheiro-body .no-preview i {
            font-size: 48px;
            display: block;
            margin-bottom: 15px;
        }
        .sem-ficheiros {
            background: white;
            padding: 60px 30px;
            text-align: center;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .sem-ficheiros i {
            font-size: 64px;
            color: #bdc3c7;
            margin-bottom: 20px;
        }
        .sem-ficheiros h3 {
            color: #7f8c8d;
            margin-bottom: 10px;
        }
        .sem-ficheiros p {
            color: #95a5a6;
        }

        @media print {
            body {
                background: white;
                padding: 0;
            }
            .header {
                box-shadow: none;
                border-bottom: 2px solid #e9ecef;
                border-radius: 0;
                margin-bottom: 20px;
            }
            .btn-print {
                display: none !important;
            }
            .ficheiro-card {
                box-shadow: none;
                border: 1px solid #e9ecef;
                margin-bottom: 20px;
            }
            .ficheiro-body {
                min-height: 400px;
            }
            .ficheiro-body img {
                max-height: 500px;
            }
            .ficheiro-body .pdf-container iframe,
            .ficheiro-body .pdf-container embed {
                height: 500px;
            }
            .page-break {
                page-break-after: always;
            }
        }
    </style>
    <!-- Font Awesome para ícones -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <!-- Cabeçalho -->
        <div class="header">
            <div>
                <h1><i class="fas fa-file-alt"></i> <?= $titulo ?></h1>
                <div class="info">
                    <strong>Lote:</strong> <?= htmlspecialchars($lote_info['Lote']) ?> &nbsp;|&nbsp;
                    <strong>Estufa:</strong> <?= htmlspecialchars($lote_info['Estufa']) ?> &nbsp;|&nbsp;
                    <strong>Data:</strong> <?= htmlspecialchars($lote_info['Data']) ?> &nbsp;|&nbsp;
                    <strong>Total de documentos:</strong> <?= count($ficheiros) ?>
                </div>
            </div>
            <button class="btn-print" onclick="window.print()">
                <i class="fas fa-print"></i> Imprimir
            </button>
        </div>

        <?php if (count($ficheiros) === 0): ?>
            <div class="sem-ficheiros">
                <i class="fas fa-folder-open"></i>
                <h3>Nenhum ficheiro encontrado</h3>
                <p>Não existem ficheiros do tipo "<?= $titulo ?>" associados a este lote.</p>
            </div>
        <?php else: ?>
            <!-- Lista de ficheiros -->
            <?php foreach ($ficheiros as $ficheiro): 
                $caminho = $ficheiro['CaminhoFicheiro'];
                $extensao = strtolower($ficheiro['Extensao']);
                $is_image = in_array($extensao, ['jpg', 'jpeg', 'png', 'gif']);
                $is_pdf = $extensao == 'pdf';
                $is_excel = in_array($extensao, ['xlsx', 'xls']);
                $is_word = in_array($extensao, ['doc', 'docx']);
                $is_csv = $extensao == 'csv';
            ?>
                <div class="ficheiro-card">
                    <div class="ficheiro-header">
                        <div>
                            <span class="nome">
                                <i class="fas <?= $is_image ? 'fa-image' : ($is_pdf ? 'fa-file-pdf' : ($is_excel ? 'fa-file-excel' : ($is_word ? 'fa-file-word' : 'fa-file'))) ?>"></i>
                                <?= htmlspecialchars($ficheiro['NomeFicheiro']) ?>
                            </span>
                            <?php if (!empty($ficheiro['Descricao'])): ?>
                                <span class="badge" style="background: #e9ecef; color: #495057; padding: 3px 10px; border-radius: 12px; font-size: 12px; margin-left: 10px;">
                                    <?= htmlspecialchars($ficheiro['Descricao']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="meta">
                            <span><i class="far fa-calendar-alt"></i> <?= date('d/m/Y H:i', strtotime($ficheiro['UploadedAt'])) ?></span>
                            <span><i class="far fa-user"></i> <?= htmlspecialchars($ficheiro['UploadedBy']) ?></span>
                        </div>
                    </div>
                    <div class="ficheiro-body">
                        <?php if ($is_image && file_exists($caminho)): ?>
                            <img src="<?= htmlspecialchars($caminho) ?>" alt="<?= htmlspecialchars($ficheiro['NomeFicheiro']) ?>">
                        <?php elseif ($is_pdf && file_exists($caminho)): ?>
                            <div class="pdf-container">
                                <embed src="<?= htmlspecialchars($caminho) . '?t=' . time() ?>" type="application/pdf" 
                                       style="width:100%; height:700px;" />
                            </div>
                        <?php elseif (file_exists($caminho) && ($is_excel || $is_word || $is_csv)): ?>
                            <div class="no-preview">
                                <i class="fas <?= $is_excel ? 'fa-file-excel' : ($is_word ? 'fa-file-word' : 'fa-file-csv') ?>"></i>
                                <p style="font-size: 18px; font-weight: 500; color: #2c3e50;">
                                    <?= strtoupper($extensao) ?>
                                </p>
                                <p style="color: #7f8c8d; font-size: 14px;">
                                    Este tipo de ficheiro não pode ser visualizado diretamente no navegador.
                                </p>
                                <p style="margin-top: 15px;">
                                    <a href="<?= htmlspecialchars($caminho) ?>" target="_blank" class="btn btn-primary" style="color: #3498db; text-decoration: none; border: 1px solid #3498db; padding: 8px 20px; border-radius: 5px;">
                                        <i class="fas fa-download"></i> Download
                                    </a>
                                </p>
                            </div>
                        <?php else: ?>
                            <div class="no-preview">
                                <i class="fas fa-file"></i>
                                <p style="color: #7f8c8d;">Ficheiro não encontrado no servidor.</p>
                                <p style="font-size: 13px; color: #95a5a6;">Caminho: <?= htmlspecialchars($caminho) ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Script para abrir automaticamente a impressão (opcional) -->
    <script>
        // Descomente a linha abaixo se quiser que a impressão abra automaticamente ao carregar a página
        // window.onload = function() { window.print(); };
    </script>
</body>
</html>