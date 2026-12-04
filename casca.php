<?php
require_once "config.php";
require_once "security_helpers.php";
checkAuth();

$mensagem = '';
$tipoMensagem = '';

// ============================================
// PROCESSAR SUBMISSÃO DE NOVO REGISTO
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'adicionar') {
        $dataRegisto = !empty($_POST['data_registo']) ? $_POST['data_registo'] : date('Y-m-d');
        $numRolos = isset($_POST['num_rolos']) ? intval($_POST['num_rolos']) : 0;
        $comprimentoTotal = isset($_POST['comprimento_total']) ? floatval(str_replace(',', '.', $_POST['comprimento_total'])) : 0;
        $volumeTotal = isset($_POST['volume_total']) ? floatval(str_replace(',', '.', $_POST['volume_total'])) : 0;
        $percentagemCasca = isset($_POST['percentagem_casca']) ? floatval(str_replace(',', '.', $_POST['percentagem_casca'])) : 0;

        if ($volumeTotal > 0 && $percentagemCasca >= 0) {
            $volumeCasca = $volumeTotal * ($percentagemCasca / 100);

            $stmt = $link->prepare("INSERT INTO tblcasca (data_registo, num_rolos, comprimento_total, volume_total, percentagem_casca, volume_casca) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sidddd", $dataRegisto, $numRolos, $comprimentoTotal, $volumeTotal, $percentagemCasca, $volumeCasca);

            if ($stmt->execute()) {
                $mensagem = "Registo adicionado com sucesso! Volume de casca calculado: " . number_format($volumeCasca, 3, ',', '.') . " m³.";
                $tipoMensagem = "success";
            } else {
                $mensagem = "Erro ao gravar o registo: " . $stmt->error;
                $tipoMensagem = "danger";
            }
            $stmt->close();
        } else {
            $mensagem = "Por favor, introduza um Volume Total superior a zero e uma percentagem válida.";
            $tipoMensagem = "danger";
        }
    } elseif ($_POST['action'] === 'editar' && isset($_POST['edit_id'])) {
        $editId = intval($_POST['edit_id']);
        $dataRegisto = !empty($_POST['data_registo']) ? $_POST['data_registo'] : date('Y-m-d');
        $numRolos = isset($_POST['num_rolos']) ? intval($_POST['num_rolos']) : 0;
        $comprimentoTotal = isset($_POST['comprimento_total']) ? floatval(str_replace(',', '.', $_POST['comprimento_total'])) : 0;
        $volumeTotal = isset($_POST['volume_total']) ? floatval(str_replace(',', '.', $_POST['volume_total'])) : 0;
        $percentagemCasca = isset($_POST['percentagem_casca']) ? floatval(str_replace(',', '.', $_POST['percentagem_casca'])) : 0;

        if ($editId > 0 && $volumeTotal > 0 && $percentagemCasca >= 0) {
            $volumeCasca = $volumeTotal * ($percentagemCasca / 100);

            $stmt = $link->prepare("UPDATE tblcasca SET data_registo = ?, num_rolos = ?, comprimento_total = ?, volume_total = ?, percentagem_casca = ?, volume_casca = ? WHERE id = ?");
            $stmt->bind_param("siddddi", $dataRegisto, $numRolos, $comprimentoTotal, $volumeTotal, $percentagemCasca, $volumeCasca, $editId);

            if ($stmt->execute()) {
                $mensagem = "Registo atualizado com sucesso! Novo volume de casca: " . number_format($volumeCasca, 3, ',', '.') . " m³.";
                $tipoMensagem = "success";
            } else {
                $mensagem = "Erro ao atualizar o registo: " . $stmt->error;
                $tipoMensagem = "danger";
            }
            $stmt->close();
        } else {
            $mensagem = "Por favor, introduza um Volume Total superior a zero e uma percentagem válida.";
            $tipoMensagem = "danger";
        }
    } elseif ($_POST['action'] === 'eliminar' && isset($_POST['delete_id'])) {
        $deleteId = intval($_POST['delete_id']);
        $stmt = $link->prepare("DELETE FROM tblcasca WHERE id = ?");
        $stmt->bind_param("i", $deleteId);
        if ($stmt->execute()) {
            $mensagem = "Registo eliminado com sucesso.";
            $tipoMensagem = "success";
        } else {
            $mensagem = "Erro ao eliminar o registo.";
            $tipoMensagem = "danger";
        }
        $stmt->close();
    }
}

// ============================================
// OBTER ÚLTIMA PERCENTAGEM USADA (SUGESTÃO PADRÃO)
// ============================================
$ultimaPercentagem = 5.00;
$resUltimaPct = $link->query("SELECT percentagem_casca FROM tblcasca ORDER BY id DESC LIMIT 1");
if ($resUltimaPct && $rowPct = $resUltimaPct->fetch_assoc()) {
    $ultimaPercentagem = floatval($rowPct['percentagem_casca']);
    $resUltimaPct->free();
}

// ============================================
// FILTROS DE PESQUISA NA TABELA
// ============================================
$filtroInicio = isset($_GET['inicio']) && !empty($_GET['inicio']) ? $_GET['inicio'] : date('Y-m-01');
$filtroFim = isset($_GET['fim']) && !empty($_GET['fim']) ? $_GET['fim'] : date('Y-m-d');

$registos = [];
$totais = [
    'num_rolos' => 0,
    'comprimento_total' => 0,
    'volume_total' => 0,
    'volume_casca' => 0
];

$stmtList = $link->prepare("SELECT * FROM tblcasca WHERE data_registo BETWEEN ? AND ? ORDER BY data_registo DESC, id DESC");
$stmtList->bind_param("ss", $filtroInicio, $filtroFim);
$stmtList->execute();
$resList = $stmtList->get_result();

while ($row = $resList->fetch_assoc()) {
    $registos[] = $row;
    $totais['num_rolos'] += intval($row['num_rolos']);
    $totais['comprimento_total'] += floatval($row['comprimento_total']);
    $totais['volume_total'] += floatval($row['volume_total']);
    $totais['volume_casca'] += floatval($row['volume_casca']);
}
$stmtList->close();

$percentagemMedia = $totais['volume_total'] > 0 ? ($totais['volume_casca'] / $totais['volume_total'] * 100) : 0;
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <title>Cálculo de Casca Produzida</title>
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #3498db;
            --success: #28a745;
            --danger: #dc3545;
            --warning: #ffc107;
            --info: #17a2b8;
        }

        * { box-sizing: border-box; }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--fundo);
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 3px solid var(--secondary);
        }

        .page-header h1 {
            color: var(--primary);
            margin: 0;
            font-size: 28px;
        }

        .filter-badge {
            background: var(--secondary);
            color: white;
            padding: 8px 18px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
        }

        .alert {
            padding: 12px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 600;
            font-size: 14px;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid var(--success);
        }

        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid var(--danger);
        }

        .section {
            background: var(--superficie);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
        }

        .section-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f0f0f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        .section-title .badge {
            font-size: 13px;
            font-weight: 600;
            padding: 4px 12px;
            border-radius: 12px;
            background: var(--secondary);
            color: white;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            align-items: end;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            font-size: 13px;
            color: #555;
            margin-bottom: 5px;
        }

        .form-group input {
            width: 100%;
            padding: 9px 12px;
            border: 2px solid var(--borda);
            border-radius: 6px;
            font-size: 14px;
            transition: border-color 0.3s;
        }

        .form-group input:focus {
            border-color: var(--secondary);
            outline: none;
        }

        .preview-box {
            background: var(--superficie-2);
            border: 2px dashed var(--success);
            border-radius: 6px;
            padding: 7px 12px;
            text-align: center;
        }

        .preview-box .preview-label {
            font-size: 11px;
            text-transform: uppercase;
            color: var(--texto-suave);
            font-weight: 600;
        }

        .preview-box .preview-value {
            font-size: 18px;
            font-weight: 700;
            color: var(--success);
        }

        .btn-primary {
            background: var(--secondary);
            color: white;
            border: none;
            padding: 10px 22px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s;
            height: 42px;
            width: 100%;
        }

        .btn-primary:hover {
            background: #2980b9;
        }

        .btn-success {
            background: var(--success);
            color: white;
            border: none;
            padding: 10px 22px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s;
            height: 42px;
            width: 100%;
        }

        .btn-success:hover {
            background: #218838;
        }

        .btn-danger-sm {
            background: var(--danger);
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: opacity 0.2s;
        }

        .btn-danger-sm:hover {
            opacity: 0.85;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: var(--superficie);
            border-radius: 10px;
            padding: 18px 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            text-align: center;
            transition: transform 0.2s;
            border-top: 4px solid var(--secondary);
        }

        .stat-card:hover {
            transform: translateY(-3px);
        }

        .stat-card .stat-value {
            font-size: 26px;
            font-weight: 700;
            color: var(--primary);
            margin: 8px 0 4px;
        }

        .stat-card .stat-label {
            font-size: 13px;
            color: var(--texto-suave);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-card .stat-sub {
            font-size: 12px;
            color: #999;
        }

        .stat-card.total { border-top-color: var(--primary); }
        .stat-card.info { border-top-color: var(--info); }
        .stat-card.warning { border-top-color: var(--warning); }
        .stat-card.success { border-top-color: var(--success); }

        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        table th {
            background: var(--primary);
            color: white;
            padding: 10px 12px;
            text-align: center;
            font-weight: 600;
            white-space: nowrap;
        }

        table td {
            padding: 9px 12px;
            text-align: center;
            border-bottom: 1px solid var(--borda);
        }

        table tr:hover td {
            background: var(--superficie-2);
        }

        table .total-row {
            background: var(--superficie-2) !important;
            font-weight: 700;
        }

        table .total-row td {
            border-top: 2px solid var(--primary);
        }

        .text-success { color: var(--success); }
        .no-data {
            color: var(--texto-suave);
            text-align: center;
            padding: 30px 0;
            font-style: italic;
        }

        .confirm-inline {
            display: inline-flex;
            gap: 4px;
            align-items: center;
        }

        tbody tr.clickable-row {
            cursor: pointer;
        }

        /* Estilos do Modal de Edição */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.55);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            padding: 15px;
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal-box {
            background: var(--superficie, #ffffff);
            border-radius: 10px;
            width: 100%;
            max-width: 560px;
            padding: 24px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
            animation: modalFadeIn 0.2s ease-out;
        }

        @keyframes modalFadeIn {
            from { opacity: 0; transform: translateY(-12px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-bottom: 12px;
            margin-bottom: 18px;
            border-bottom: 2px solid #f0f0f0;
        }

        .modal-header h3 {
            margin: 0;
            font-size: 20px;
            color: var(--primary);
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            line-height: 1;
            color: #888;
            cursor: pointer;
        }

        .modal-close:hover {
            color: var(--danger);
        }

        .modal-form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }

        .modal-form-grid .full-width {
            grid-column: 1 / -1;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #eee;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            height: 42px;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>

    <div class="container">
        <div class="page-header">
            <h1>🌲 Cálculo de Casca Produzida</h1>
            <span class="filter-badge">📅 <?php echo date('d/m/Y', strtotime($filtroInicio)) . ' a ' . date('d/m/Y', strtotime($filtroFim)); ?></span>
        </div>

        <?php if (!empty($mensagem)): ?>
            <div class="alert alert-<?php echo $tipoMensagem; ?>">
                <?php echo htmlspecialchars($mensagem); ?>
            </div>
        <?php endif; ?>

        <!-- FORMULÁRIO DE INSERÇÃO -->
        <div class="section">
            <div class="section-title">
                <span>➕ Novo Registo de Descasque</span>
                <span class="badge">Cálculo Automático</span>
            </div>

            <form method="post" action="casca.php?inicio=<?php echo urlencode($filtroInicio); ?>&fim=<?php echo urlencode($filtroFim); ?>">
                <input type="hidden" name="action" value="adicionar">

                <div class="form-grid">
                    <div class="form-group">
                        <label for="data_registo">Data</label>
                        <input type="date" id="data_registo" name="data_registo" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="num_rolos">Nº de Rolos</label>
                        <input type="number" id="num_rolos" name="num_rolos" min="0" step="1" placeholder="Ex: 150" required>
                    </div>

                    <div class="form-group">
                        <label for="comprimento_total">Comprimento Total (m)</label>
                        <input type="number" id="comprimento_total" name="comprimento_total" min="0" step="0.001" placeholder="Ex: 375.500" required>
                    </div>

                    <div class="form-group">
                        <label for="volume_total">Volume Total (m³)</label>
                        <input type="number" id="volume_total" name="volume_total" min="0.001" step="0.001" placeholder="Ex: 45.250" oninput="calcularPreviewCasca()" required>
                    </div>

                    <div class="form-group">
                        <label for="percentagem_casca">Percentagem de Casca (%)</label>
                        <input type="number" id="percentagem_casca" name="percentagem_casca" min="0" max="100" step="0.01" value="<?php echo number_format($ultimaPercentagem, 2, '.', ''); ?>" oninput="calcularPreviewCasca()" required>
                    </div>

                    <div class="form-group">
                        <div class="preview-box">
                            <div class="preview-label">Casca Produzida (Prévia)</div>
                            <div class="preview-value" id="previewCasca">0,000 m³</div>
                        </div>
                    </div>

                    <div class="form-group">
                        <button type="submit" class="btn-success">💾 Gravar Registo</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- CARDS DE RESUMO DO PERÍODO -->
        <div class="stats-grid">
            <div class="stat-card total">
                <div class="stat-label">🪵 Total Nº Rolos</div>
                <div class="stat-value"><?php echo number_format($totais['num_rolos'], 0, ',', '.'); ?></div>
                <div class="stat-sub"><?php echo count($registos); ?> registo(s)</div>
            </div>

            <div class="stat-card info">
                <div class="stat-label">📏 Comprimento Total</div>
                <div class="stat-value"><?php echo number_format($totais['comprimento_total'], 2, ',', '.'); ?> m</div>
                <div class="stat-sub">Soma do período</div>
            </div>

            <div class="stat-card warning">
                <div class="stat-label">📦 Volume Total Rolaria</div>
                <div class="stat-value"><?php echo number_format($totais['volume_total'], 3, ',', '.'); ?> m³</div>
                <div class="stat-sub">Entrada descasque</div>
            </div>

            <div class="stat-card success">
                <div class="stat-label">🌲 Casca Produzida</div>
                <div class="stat-value text-success"><?php echo number_format($totais['volume_casca'], 3, ',', '.'); ?> m³</div>
                <div class="stat-sub">Média: <?php echo number_format($percentagemMedia, 2, ',', '.'); ?>%</div>
            </div>
        </div>

        <!-- TABELA DE REGISTOS -->
        <div class="section">
            <div class="section-title">
                <span>📋 Histórico de Casca Produzida</span>

                <form method="get" action="casca.php" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                    <input type="date" name="inicio" value="<?php echo htmlspecialchars($filtroInicio); ?>" style="padding:5px 10px; border:1px solid var(--borda); border-radius:6px;">
                    <span style="font-size:13px; color:#666;">até</span>
                    <input type="date" name="fim" value="<?php echo htmlspecialchars($filtroFim); ?>" style="padding:5px 10px; border:1px solid var(--borda); border-radius:6px;">
                    <button type="submit" class="btn-primary" style="height:34px; padding:0 15px; width:auto;">🔍 Filtrar</button>
                </form>
            </div>

            <?php if (count($registos) > 0): ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Nº de Rolos</th>
                            <th>Comprimento Total (m)</th>
                            <th>Volume Total (m³)</th>
                            <th>Percentagem (%)</th>
                            <th>Casca Produzida (m³)</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($registos as $reg): ?>
                        <tr class="clickable-row"
                            title="Clique para editar este registo"
                            onclick="abrirModalEdicao(this)"
                            data-id="<?php echo intval($reg['id']); ?>"
                            data-data="<?php echo htmlspecialchars($reg['data_registo']); ?>"
                            data-rolos="<?php echo intval($reg['num_rolos']); ?>"
                            data-comprimento="<?php echo number_format($reg['comprimento_total'], 3, '.', ''); ?>"
                            data-volume="<?php echo number_format($reg['volume_total'], 3, '.', ''); ?>"
                            data-percentagem="<?php echo number_format($reg['percentagem_casca'], 2, '.', ''); ?>">
                            <td><strong><?php echo date('d/m/Y', strtotime($reg['data_registo'])); ?></strong></td>
                            <td><?php echo number_format($reg['num_rolos'], 0, ',', '.'); ?></td>
                            <td><?php echo number_format($reg['comprimento_total'], 3, ',', '.'); ?></td>
                            <td><?php echo number_format($reg['volume_total'], 3, ',', '.'); ?></td>
                            <td><?php echo number_format($reg['percentagem_casca'], 2, ',', '.'); ?>%</td>
                            <td class="text-success"><strong><?php echo number_format($reg['volume_casca'], 3, ',', '.'); ?></strong></td>
                            <td onclick="event.stopPropagation();">
                                <form method="post" action="casca.php?inicio=<?php echo urlencode($filtroInicio); ?>&fim=<?php echo urlencode($filtroFim); ?>" style="display:inline;">
                                    <input type="hidden" name="action" value="eliminar">
                                    <input type="hidden" name="delete_id" value="<?php echo intval($reg['id']); ?>">
                                    <button type="button" class="btn-danger-sm" onclick="mostrarConfirmacao(this)">🗑️ Eliminar</button>
                                    <span class="confirm-inline" style="display:none;">
                                        <button type="submit" class="btn-danger-sm" style="background:#a71d2a;">Confirmar</button>
                                        <button type="button" class="btn-danger-sm" style="background:#6c757d;" onclick="cancelarConfirmacao(this)">Cancelar</button>
                                    </span>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="total-row">
                            <td>TOTAL</td>
                            <td><?php echo number_format($totais['num_rolos'], 0, ',', '.'); ?></td>
                            <td><?php echo number_format($totais['comprimento_total'], 3, ',', '.'); ?></td>
                            <td><?php echo number_format($totais['volume_total'], 3, ',', '.'); ?></td>
                            <td><?php echo number_format($percentagemMedia, 2, ',', '.'); ?>%</td>
                            <td class="text-success"><?php echo number_format($totais['volume_casca'], 3, ',', '.'); ?></td>
                            <td>-</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <?php else: ?>
                <p class="no-data">📭 Nenhum registo de casca encontrado para o período selecionado.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- MODAL DE EDIÇÃO DE REGISTO -->
    <div class="modal-overlay" id="modalEditarCasca" onclick="fecharModalSeFundo(event)">
        <div class="modal-box">
            <div class="modal-header">
                <h3>✏️ Editar Registo de Descasque</h3>
                <button type="button" class="modal-close" onclick="fecharModalEdicao()">&times;</button>
            </div>

            <form method="post" action="casca.php?inicio=<?php echo urlencode($filtroInicio); ?>&fim=<?php echo urlencode($filtroFim); ?>">
                <input type="hidden" name="action" value="editar">
                <input type="hidden" name="edit_id" id="edit_id">

                <div class="modal-form-grid">
                    <div class="form-group">
                        <label for="edit_data_registo">Data</label>
                        <input type="date" id="edit_data_registo" name="data_registo" required>
                    </div>

                    <div class="form-group">
                        <label for="edit_num_rolos">Nº de Rolos</label>
                        <input type="number" id="edit_num_rolos" name="num_rolos" min="0" step="1" required>
                    </div>

                    <div class="form-group">
                        <label for="edit_comprimento_total">Comprimento Total (m)</label>
                        <input type="number" id="edit_comprimento_total" name="comprimento_total" min="0" step="0.001" required>
                    </div>

                    <div class="form-group">
                        <label for="edit_volume_total">Volume Total (m³)</label>
                        <input type="number" id="edit_volume_total" name="volume_total" min="0.001" step="0.001" oninput="calcularPreviewEdicao()" required>
                    </div>

                    <div class="form-group">
                        <label for="edit_percentagem_casca">Percentagem de Casca (%)</label>
                        <input type="number" id="edit_percentagem_casca" name="percentagem_casca" min="0" max="100" step="0.01" oninput="calcularPreviewEdicao()" required>
                    </div>

                    <div class="form-group">
                        <div class="preview-box">
                            <div class="preview-label">Casca Produzida (Recalculada)</div>
                            <div class="preview-value" id="editPreviewCasca">0,000 m³</div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="fecharModalEdicao()">Cancelar</button>
                    <button type="submit" class="btn-success" style="width: auto;">💾 Guardar Alterações</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function calcularPreviewCasca() {
        const volume = parseFloat(document.getElementById('volume_total').value) || 0;
        const percentagem = parseFloat(document.getElementById('percentagem_casca').value) || 0;
        const casca = volume * (percentagem / 100);

        document.getElementById('previewCasca').textContent =
            casca.toLocaleString('pt-PT', { minimumFractionDigits: 3, maximumFractionDigits: 3 }) + ' m³';
    }

    function calcularPreviewEdicao() {
        const volume = parseFloat(document.getElementById('edit_volume_total').value) || 0;
        const percentagem = parseFloat(document.getElementById('edit_percentagem_casca').value) || 0;
        const casca = volume * (percentagem / 100);

        document.getElementById('editPreviewCasca').textContent =
            casca.toLocaleString('pt-PT', { minimumFractionDigits: 3, maximumFractionDigits: 3 }) + ' m³';
    }

    function abrirModalEdicao(row) {
        document.getElementById('edit_id').value = row.dataset.id;
        document.getElementById('edit_data_registo').value = row.dataset.data;
        document.getElementById('edit_num_rolos').value = row.dataset.rolos;
        document.getElementById('edit_comprimento_total').value = row.dataset.comprimento;
        document.getElementById('edit_volume_total').value = row.dataset.volume;
        document.getElementById('edit_percentagem_casca').value = row.dataset.percentagem;

        calcularPreviewEdicao();
        document.getElementById('modalEditarCasca').classList.add('active');
    }

    function fecharModalEdicao() {
        document.getElementById('modalEditarCasca').classList.remove('active');
    }

    function fecharModalSeFundo(event) {
        if (event.target.id === 'modalEditarCasca') {
            fecharModalEdicao();
        }
    }

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            fecharModalEdicao();
        }
    });

    function mostrarConfirmacao(btn) {
        btn.style.display = 'none';
        btn.nextElementSibling.style.display = 'inline-flex';
    }

    function cancelarConfirmacao(btn) {
        const span = btn.parentElement;
        span.style.display = 'none';
        span.previousElementSibling.style.display = 'inline-block';
    }
    </script>
</body>
</html>
<?php $link->close(); ?>