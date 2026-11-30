<?php
require_once __DIR__ . '/config.php';
require_once "config.php";
checkAuth();

$loteid = isset($_GET['loteid']) ? intval($_GET['loteid']) : 0;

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

// Buscar ficheiros do lote (ativos)
$sql_files = "SELECT FicheiroID, TipoFicheiro, NomeFicheiro, Descricao, Extensao 
              FROM tbllote_ficheiros 
              WHERE LoteID = ? AND Status = 1 
              ORDER BY TipoFicheiro, UploadedAt DESC";
$stmt = mysqli_prepare($link, $sql_files);
mysqli_stmt_bind_param($stmt, "i", $loteid);
mysqli_stmt_execute($stmt);
$result_files = mysqli_stmt_get_result($stmt);
$ficheiros = [];
while ($row = mysqli_fetch_assoc($result_files)) {
    $ficheiros[] = $row;
}
mysqli_stmt_close($stmt);

// Função para obter os tipos de ficheiros
function getTiposFicheiro() {
    return [
        'grafico' => 'Gráficos',
        'tabela_temperaturas' => 'Tabelas de Temperaturas'
    ];
}

$tipos = getTiposFicheiro();

// Agrupar ficheiros por tipo
$ficheiros_agrupados = [];
foreach ($ficheiros as $ficheiro) {
    $tipo = $ficheiro['TipoFicheiro'];
    if (!isset($ficheiros_agrupados[$tipo])) {
        $ficheiros_agrupados[$tipo] = [];
    }
    $ficheiros_agrupados[$tipo][] = $ficheiro;
}

$tem_ficheiros = count($ficheiros) > 0;
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Selecionar Ficheiros - Relatório do Lote</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: #f4f6f9;
            padding: 20px;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
        }
        .card {
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border: none;
        }
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px 10px 0 0 !important;
            padding: 20px;
        }
        .card-header h4 {
            margin: 0;
        }
        .card-body {
            padding: 30px;
        }
        .lote-info {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .file-group {
            border: 1px solid #e9ecef;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            background: #fff;
            transition: all 0.3s;
        }
        .file-group:hover {
            border-color: #667eea;
            box-shadow: 0 2px 5px rgba(102, 126, 234, 0.1);
        }
        .file-group .group-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        .file-group .group-header h6 {
            margin: 0;
            color: #495057;
        }
        .file-item {
            padding: 8px 12px;
            border-left: 3px solid #667eea;
            margin: 8px 0;
            background: #f8f9fa;
            border-radius: 4px;
        }
        .file-item .form-check {
            margin: 0;
        }
        .file-item .form-check-label {
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .file-item .form-check-label i {
            color: #667eea;
        }
        .file-item .file-desc {
            font-size: 12px;
            color: #6c757d;
            margin-left: 30px;
        }
        .btn-actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
            flex-wrap: wrap;
        }
        .badge-tipo {
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 500;
        }
        .badge-grafico { background: #e3f2fd; color: #0d47a1; }
        .badge-tabela_temperaturas { background: #f3e5f5; color: #4a148c; }
        .badge-relatorio { background: #e8f5e9; color: #1b5e20; }
        .badge-ficha_tecnica { background: #fff3e0; color: #e65100; }
        .badge-certificado { background: #fce4ec; color: #880e4f; }
        .badge-outro { background: #eceff1; color: #263238; }
        
        .select-all-container {
            padding: 10px 0;
            border-bottom: 2px dashed #dee2e6;
            margin-bottom: 20px;
        }
        
        .no-files {
            text-align: center;
            padding: 40px 20px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        .no-files i {
            font-size: 48px;
            color: #dee2e6;
        }
        
        .relatorio-option {
            background: #e8f5e9;
            border: 2px solid #4caf50;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
        .relatorio-option .form-check {
            margin: 0;
        }
        .relatorio-option .form-check-label {
            font-weight: 500;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="card-header">
                <h4><i class="fas fa-print"></i> Imprimir Relatório do Lote</h4>
            </div>
            <div class="card-body">
                <!-- Informações do Lote -->
                <div class="lote-info">
                    <div class="row">
                        <div class="col-md-4">
                            <strong>Lote:</strong> <?= htmlspecialchars($lote['Lote']) ?>
                        </div>
                        <div class="col-md-4">
                            <strong>Estufa:</strong> <?= htmlspecialchars($lote['Estufa']) ?>
                        </div>
                        <div class="col-md-4">
                            <strong>Data:</strong> <?= date('d/m/Y', strtotime($lote['Data'])) ?>
                        </div>
                    </div>
                </div>

                <form method="POST" action="lote_report_merge.php" target="_blank" id="formSelecao">
                    <input type="hidden" name="loteid" value="<?= $loteid ?>">

                    <!-- Opção: Relatório do Lote (sempre incluído) -->
                    <div class="relatorio-option">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="incluir_relatorio" name="incluir_relatorio" value="1" checked disabled>
                            <label class="form-check-label" for="incluir_relatorio">
                                <i class="fas fa-file-pdf text-success"></i>
                                <strong>Relatório do Lote</strong>
                                <span class="text-muted">(sempre incluído)</span>
                            </label>
                        </div>
                        <input type="hidden" name="incluir_relatorio" value="1">
                    </div>

                    <?php if ($tem_ficheiros): ?>
                        <!-- Selecionar Todos os Ficheiros -->
                        <div class="select-all-container">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="selectAll" checked>
                                <label class="form-check-label" for="selectAll">
                                    <strong><i class="fas fa-check-double"></i> Selecionar todos os ficheiros</strong>
                                </label>
                            </div>
                        </div>

                        <!-- Ficheiros por Tipo -->
                        <?php foreach ($ficheiros_agrupados as $tipo => $files): 
                            $tipo_label = $tipos[$tipo] ?? ucfirst($tipo);
                            $badge_class = 'badge-' . $tipo;
                        ?>
                            <div class="file-group">
                                <div class="group-header">
                                    <h6>
                                        <span class="badge-tipo <?= $badge_class ?>">
                                            <?= htmlspecialchars($tipo_label) ?>
                                        </span>
                                        <span class="text-muted" style="font-size: 14px; font-weight: normal;">
                                            (<?= count($files) ?> ficheiro<?= count($files) > 1 ? 's' : '' ?>)
                                        </span>
                                    </h6>
                                    <div class="form-check">
                                        <input class="form-check-input select-group" type="checkbox" 
                                               data-group="<?= $tipo ?>" checked>
                                        <label class="form-check-label" style="font-size: 12px; cursor: pointer;">
                                            Selecionar todos
                                        </label>
                                    </div>
                                </div>
                                
                                <?php foreach ($files as $ficheiro): ?>
                                    <div class="file-item">
                                        <div class="form-check">
                                            <input class="form-check-input file-checkbox" 
                                                   type="checkbox" 
                                                   name="ficheiros[]" 
                                                   value="<?= $ficheiro['FicheiroID'] ?>"
                                                   id="file_<?= $ficheiro['FicheiroID'] ?>"
                                                   data-group="<?= $tipo ?>"
                                                   checked>
                                            <label class="form-check-label" for="file_<?= $ficheiro['FicheiroID'] ?>">
                                                <i class="fas fa-file"></i>
                                                <?= htmlspecialchars($ficheiro['NomeFicheiro']) ?>
                                                <?php if (!empty($ficheiro['Descricao'])): ?>
                                                    <small class="text-muted">(<?= htmlspecialchars($ficheiro['Descricao']) ?>)</small>
                                                <?php endif; ?>
                                            </label>
                                            <?php if (!empty($ficheiro['Descricao'])): ?>
                                                <div class="file-desc">
                                                    <small class="text-muted"><?= htmlspecialchars($ficheiro['Descricao']) ?></small>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>

                        <div class="btn-actions">
                            <button type="submit" name="gerar_pdf" class="btn btn-primary btn-lg flex-fill">
                                <i class="fas fa-file-pdf"></i> Gerar PDF Completo
                            </button>
                            <a href="editarlote.php" class="btn btn-secondary btn-lg flex-fill">
                                <i class="fas fa-arrow-left"></i> Voltar
                            </a>
                        </div>

                    <?php else: ?>
                        <!-- Sem ficheiros -->
                        <div class="no-files">
                            <i class="fas fa-file"></i>
                            <h5 class="mt-3">Nenhum ficheiro encontrado</h5>
                            <p class="text-muted">Este lote não possui ficheiros associados.</p>
                            <p class="text-muted small">O relatório do lote será gerado sem ficheiros adicionais.</p>
                            <div class="btn-actions justify-content-center">
                                <button type="submit" name="gerar_pdf" class="btn btn-primary">
                                    <i class="fas fa-file-pdf"></i> Gerar Relatório
                                </button>
                                <a href="editarlote.php?openlote=<?= $loteid ?>" class="btn btn-success">
                                    <i class="fas fa-upload"></i> Adicionar Ficheiros
                                </a>
                                <a href="editarlote.php" class="btn btn-secondary">
                                    <i class="fas fa-arrow-left"></i> Voltar
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const selectAll = document.getElementById('selectAll');
            const fileCheckboxes = document.querySelectorAll('.file-checkbox');
            const groupCheckboxes = document.querySelectorAll('.select-group');

            if (selectAll) {
                selectAll.addEventListener('change', function() {
                    const isChecked = this.checked;
                    fileCheckboxes.forEach(cb => cb.checked = isChecked);
                    groupCheckboxes.forEach(cb => cb.checked = isChecked);
                });
            }

            groupCheckboxes.forEach(groupCb => {
                groupCb.addEventListener('change', function() {
                    const group = this.dataset.group;
                    const groupFiles = document.querySelectorAll(`.file-checkbox[data-group="${group}"]`);
                    groupFiles.forEach(cb => cb.checked = this.checked);
                    updateSelectAll();
                });
            });

            fileCheckboxes.forEach(cb => {
                cb.addEventListener('change', function() {
                    const group = this.dataset.group;
                    const groupFiles = document.querySelectorAll(`.file-checkbox[data-group="${group}"]`);
                    const allChecked = Array.from(groupFiles).every(c => c.checked);
                    const groupCb = document.querySelector(`.select-group[data-group="${group}"]`);
                    if (groupCb) groupCb.checked = allChecked;
                    updateSelectAll();
                });
            });

            function updateSelectAll() {
                if (selectAll) {
                    const allChecked = Array.from(fileCheckboxes).every(cb => cb.checked);
                    selectAll.checked = allChecked;
                }
            }

            document.getElementById('formSelecao').addEventListener('submit', function(e) {
                const selected = document.querySelectorAll('.file-checkbox:checked');
                if (selected.length === 0) {
                    if (!confirm('Nenhum ficheiro selecionado. Deseja gerar apenas o relatório do lote?')) {
                        e.preventDefault();
                        return;
                    }
                }
            });
        });
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>