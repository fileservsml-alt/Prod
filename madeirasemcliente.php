<?php
// Initialize the session
require_once "config.php";
checkAuth();
?>
<!DOCTYPE html>
<html lang="pt">
<head>
	<?php include 'header.php'; ?>
	<style>
        body {
            line-height: 1.2;
        }
        .container {
            padding: 0.25rem;
            max-width: 99%;
        }
        .form-group, .form-row {
            margin-bottom: 0.3rem;
        }
        .form-control, .btn {
            padding: 0.2rem 0.4rem;
            font-size: 0.85rem;
            height: auto;
            line-height: 1.2;
        }
        select.form-control {
            height: calc(1.2rem + 0.8rem);
        }
        table {
            font-size: 0.82rem;
            margin-bottom: 0.5rem;
        }
        table th, table td {
            padding: 0.2rem 0.3rem;
        }
        h2 {
            font-size: 1.3rem;
            margin: 0.5rem 0;
        }
        h3 {
            font-size: 1.1rem;
            margin: 0.3rem 0;
        }
        h4 {
            font-size: 1rem;
            margin: 0.3rem 0;
        }
        
        .quality-container {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 2%;
            margin: 0 auto;
            max-width: 1100px;
            padding: 0.25rem;
        }

        .quality-column {
            width: 48%;
            background-color: var(--superficie-2);
            border-radius: 10px;
            padding: 10px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }

        .group-details {
            margin-left: 5px;
            flex-grow: 1;
        }

        .group-details div {
            margin-bottom: 2px;
        }

        .group-header {
            display: flex;
            justify-content: space-between;
            padding: 0.2rem;
            border-bottom: 1px solid var(--borda);
        }

        .malote-group {
            margin-bottom: 0.3rem;
            background-color: #ddd;
            border: 1px solid var(--borda);
            border-radius: 0.3rem;
            padding: 0.3rem;
        }

        .clearfix::after {
            content: "";
            clear: both;
            display: table;
        }

        .report-button {
            clear: both;
            text-align: center;
            margin-top: 0.5rem;
        }
        
        .table-container {
            max-height: 700px;
            overflow-y: auto;
            position: relative;
        }

        .table-container thead th {
            position: sticky;
            top: 0;
            background-color: var(--superficie-2);
            z-index: 10;
        }

        .quality-column {
            display: flex;
            flex-direction: column;
            height: 100%;
        }

        .group-body {
            flex-grow: 1;
            overflow: hidden;
        }

        /* Estado colors */
        tr.estado-4,
        tr.estado-4 td {
            --bs-table-bg: rgb(238, 177, 8) !important;
            background-color: rgb(238, 177, 8) !important;
            color: #000 !important;
        }

        tr.estado-5,
        tr.estado-5 td {
            --bs-table-bg: rgb(133, 212, 231) !important;
            background-color: rgb(133, 212, 231) !important;
            color: #000 !important;
        }

        tr.estado-6,
        tr.estado-6 td {
            --bs-table-bg: rgb(218, 241, 9) !important;
            background-color: rgb(218, 241, 9) !important;
            color: #000 !important;
        }

        tr.estado-7,
        tr.estado-7 td {
            --bs-table-bg: rgb(61, 235, 18) !important;
            background-color: rgb(61, 235, 18) !important;
            color: #000 !important;
        }

        /* Estilos para os modais */
        .modal-body .table {
            margin-bottom: 0;
        }

        .modal-body .table-responsive {
            max-height: 400px;
            overflow-y: auto;
        }

        #confirmarCarga:disabled {
            cursor: not-allowed;
            opacity: 0.6;
        }

        .report-button .btn {
            margin: 0 5px;
        }

		/* Responsive adjustment */
		@media (max-width: 768px) {
			.quality-column {
				width: 100%;
				margin-bottom: 0.5rem;
			}
            
            .container {
                padding: 0.1rem;
            }
            
            .form-control, .btn {
                padding: 0.15rem 0.3rem;
                font-size: 0.8rem;
            }
		}
    </style>
</head>
<body>
	<?php include "menu.php"; ?>
    <form onsubmit="return submitForm();">
		<div class="quality-container clearfix">
            <!-- Primeira Quality Column -->
            <div class="quality-column">
            <h4>Madeira de Primeira <span id="primeira-cubico">0.000m³</span>/<?php echo number_format(calculateCubic($link, 1)/1000000000, 3, '.', ''); ?>m³</h4>
                <div class="table-container">
                    <?php
                    $query_q1 = "SELECT * FROM tblmalotes 
                                WHERE Carga IS NULL AND Estado IN (3, 4, 5, 6, 7) AND Part_qual = 1 
                                ORDER BY Part_length, Part_width, Part_thick, MaloteID ASC";
                    displayWoodGroups($link, $query_q1);
                    ?>
                </div>
            </div>

            
            <!-- Segunda Quality Column -->
            <div class="quality-column">
            <h4>Madeira de Segunda <span id="segunda-cubico">0.000m³</span>/<?php echo number_format(calculateCubic($link, 2)/1000000000, 3, '.', ''); ?>m³</h4>
                <div class="table-container">
                    <?php
                    $query_q2 = "SELECT * FROM tblmalotes 
                                WHERE Carga IS NULL AND Estado IN (3, 4, 5, 6, 7) AND Part_qual = 2 
                                ORDER BY Part_length, Part_width, Part_thick, MaloteID ASC";
                    displayWoodGroups($link, $query_q2);
                    ?>
                </div>
            </div>
        </div>
        
        <div class="report-button">
            <button type="submit" class="btn btn-primary">Gerar Relatório</button>
            <button type="button" class="btn btn-success" onclick="abrirModalCarga()">
                <i class="bi bi-plus-circle"></i> Adicionar à Carga
            </button>
        </div>
    </form>

    <!-- Modal para selecionar carga -->
    <div class="modal fade" id="cargaModal" tabindex="-1" aria-labelledby="cargaModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="cargaModalLabel">Selecionar Carga</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover" id="cargasTable">
                            <thead>
                                <tr>
                                    <th class="text-center">Selecionar</th>
                                    <th class="text-center">Carga</th>
                                    <th class="text-center">Cliente</th>
                                </tr>
                            </thead>
                            <tbody id="cargasTableBody">
                                <!-- Preenchido via AJAX -->
                            </tbody>
                        </table>
                    </div>
                    <div id="noCargasMessage" class="alert alert-warning" style="display: none;">
                        Não existem cargas disponíveis com estado = 1.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" id="confirmarCarga" disabled>
                        Confirmar e Adicionar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de confirmação -->
    <div class="modal fade" id="confirmacaoModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirmar Adição</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p>Tem certeza que deseja adicionar <strong><span id="numMalotes">0</span> malotes</strong> à carga <strong><span id="cargaSelecionada"></span></strong>?</p>
                    <p>Cliente: <strong><span id="clienteSelecionado"></span></strong></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-success" id="confirmarAdicao">
                        Sim, Adicionar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
    function calculateCubicFromSelection(selectedCheckboxes) {
        let totalCubic = 0;
        
        selectedCheckboxes.forEach(checkbox => {
            const malote = JSON.parse(atob(checkbox.value));
            // Calcula em mm³ primeiro para maior precisão
            const cubic = malote.Trav_length && malote.Trav_width && malote.Trav_thick && malote.Trav_num ?
                malote.Part_length * malote.Part_width * malote.Part_thick * malote.Part_num + malote.Trav_length * malote.Trav_width * malote.Trav_thick * malote.Trav_num :
                malote.Part_length * malote.Part_width * malote.Part_thick * malote.Part_num;
            
            totalCubic += cubic;
        });
        
        // Converte para m³ (1m³ = 1.000.000.000mm³)
        return totalCubic / 1000000000;
    }

    function updateCubicTotals() {
        // Primeira qualidade
        const primeiraCheckboxes = Array.from(document.querySelectorAll('.quality-column:first-child input[name="selected_rows[]"]:checked'));
        const primeiraCubic = calculateCubicFromSelection(primeiraCheckboxes);
        document.getElementById('primeira-cubico').textContent = primeiraCubic.toFixed(3) + 'm³';
        
        // Segunda qualidade
        const segundaCheckboxes = Array.from(document.querySelectorAll('.quality-column:last-child input[name="selected_rows[]"]:checked'));
        const segundaCubic = calculateCubicFromSelection(segundaCheckboxes);
        document.getElementById('segunda-cubico').textContent = segundaCubic.toFixed(3) + 'm³';
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('input[name="selected_rows[]"]').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                const group = this.closest('.malote-group');
                updateGroupSelectionCount(group);
                updateCubicTotals();
            });
        });
    });

    function updateGroupSelectionCount(group) {
        const checkboxes = group.querySelectorAll('input[name="selected_rows[]"]');
        const selected = group.querySelectorAll('input[name="selected_rows[]"]:checked');
        const selectedCount = group.querySelector('.selected-count');
        const totalCount = group.querySelector('.total-count');
        const groupCheckbox = group.querySelector('.select-all');
        
        selectedCount.textContent = selected.length;
        groupCheckbox.checked = selected.length === checkboxes.length;
    }
    
    function submitForm() {
        updateCubicTotals();
        
        var form = document.createElement('form');
        form.method = 'post';
        form.action = 'generate_report.php';
        form.target = '_blank';
        
        var checkboxes = document.querySelectorAll('input[name="selected_rows[]"]:checked');
        checkboxes.forEach(function(checkbox) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'selected_rows[]';
            input.value = checkbox.value;
            form.appendChild(input);
        });
        
        // Adiciona os totais cúbicos ao formulário
        const primeiraCubic = document.getElementById('primeira-cubico').textContent;
        const segundaCubic = document.getElementById('segunda-cubico').textContent;
        
        addHiddenInput(form, 'primeira_cubico', primeiraCubic);
        addHiddenInput(form, 'segunda_cubico', segundaCubic);
        
        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
        return false;
    }

    function addHiddenInput(form, name, value) {
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    }

    function toggleSelectAll(checkbox) {
        const group = checkbox.closest('.malote-group');
        const checkboxes = group.querySelectorAll('input[name="selected_rows[]"]');
        checkboxes.forEach(cb => cb.checked = checkbox.checked);
        
        // Atualiza o contador
        const selectedCount = group.querySelector('.selected-count');
        selectedCount.textContent = checkbox.checked ? checkboxes.length : 0;
        
        // Atualiza os totais cúbicos
        updateCubicTotals();
    }

    function toggleGroup(button) {
        const group = button.closest('.malote-group');
        const body = group.querySelector('.group-body');
        body.style.display = body.style.display === 'none' ? 'block' : 'none';
        button.classList.toggle('bi-caret-down-square');
        button.classList.toggle('bi-caret-up-square');
    }

    // Novas funções para o modal de carga
    let cargaSelecionadaId = null;
    let cargaSelecionadaNome = null;
    let clienteSelecionadoNome = null;

    function abrirModalCarga() {
        const selectedCheckboxes = document.querySelectorAll('input[name="selected_rows[]"]:checked');
        
        if (selectedCheckboxes.length === 0) {
            alert('Selecione pelo menos um malote para adicionar à carga.');
            return;
        }
        
        // Carregar cargas disponíveis via AJAX
        fetch('get_cargas.php?estado=1')
            .then(response => response.json())
            .then(data => {
                const tbody = document.getElementById('cargasTableBody');
                const noCargasMessage = document.getElementById('noCargasMessage');
                
                tbody.innerHTML = '';
                
                if (data.length === 0) {
                    noCargasMessage.style.display = 'block';
                } else {
                    noCargasMessage.style.display = 'none';
                    
                    data.forEach(carga => {
                        // CORREÇÃO: Usar CargasID (com 's') que é o campo retornado pelo PHP
                        const cargaId = carga.CargasID;
                        const cargaNome = carga.Carga || 'Sem número de carga atribuído';
                        const clienteNome = carga.Cliente   || 'N/A';
                        
                        const row = document.createElement('tr');
                        row.innerHTML = `
                            <td class="text-center">
                                <input type="radio" name="cargaSelect" 
                                    value="${cargaId}" 
                                    data-carga="${cargaNome}"
                                    data-cliente="${clienteNome}"
                                    onchange="selecionarCarga(this)">
                            </td>
                            <td class="text-center">${cargaNome}</td>
                            <td class="text-center">${clienteNome}</td>
                        `;
                        tbody.appendChild(row);
                    });
                }
                
                // Resetar seleção
                cargaSelecionadaId = null;
                document.getElementById('confirmarCarga').disabled = true;
                
                // Abrir modal
                const modal = new bootstrap.Modal(document.getElementById('cargaModal'));
                modal.show();
            })
            .catch(error => {
                console.error('Erro ao carregar cargas:', error);
                alert('Erro ao carregar cargas disponíveis.');
            });
    }

    function selecionarCarga(radio) {
        cargaSelecionadaId = radio.value;
        cargaSelecionadaNome = radio.dataset.carga;
        clienteSelecionadoNome = radio.dataset.cliente;
        
        document.getElementById('confirmarCarga').disabled = false;
    }

    document.getElementById('confirmarCarga').addEventListener('click', function() {
        if (!cargaSelecionadaId) {
            alert('Selecione uma carga primeiro.');
            return;
        }
        
        const selectedCheckboxes = document.querySelectorAll('input[name="selected_rows[]"]:checked');
        const numMalotes = selectedCheckboxes.length;
        
        // Preencher dados do modal de confirmação
        document.getElementById('numMalotes').textContent = numMalotes;
        document.getElementById('cargaSelecionada').textContent = cargaSelecionadaNome;
        document.getElementById('clienteSelecionado').textContent = clienteSelecionadoNome;
        
        // Fechar modal de cargas e abrir confirmação
        const cargaModal = bootstrap.Modal.getInstance(document.getElementById('cargaModal'));
        cargaModal.hide();
        
        const confirmacaoModal = new bootstrap.Modal(document.getElementById('confirmacaoModal'));
        confirmacaoModal.show();
    });

    document.getElementById('confirmarAdicao').addEventListener('click', function() {
        const selectedCheckboxes = document.querySelectorAll('input[name="selected_rows[]"]:checked');
        const malotesIds = Array.from(selectedCheckboxes).map(cb => {
            const malote = JSON.parse(atob(cb.value));
            return malote.MaloteID;
        });
        
        // Enviar dados para o servidor
        fetch('adicionar_malotes_carga.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                cargaId: cargaSelecionadaId,
                malotesIds: malotesIds
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Malotes adicionados com sucesso à carga!');
                
                // Fechar modal
                const confirmacaoModal = bootstrap.Modal.getInstance(document.getElementById('confirmacaoModal'));
                confirmacaoModal.hide();
                
                // Recarregar a página para atualizar a lista
                location.reload();
            } else {
                alert('Erro: ' + (data.message || 'Erro ao adicionar malotes.'));
            }
        })
        .catch(error => {
            console.error('Erro:', error);
            alert('Erro ao processar a solicitação.');
        });
    });
    </script>
</body>
</html>

<?php
function calculateCubic($link, $qualidade) {
    $sql = "SELECT SUM(
                (COALESCE(Part_length, 0) * COALESCE(Part_width, 0) * COALESCE(Part_thick, 0) * COALESCE(Part_num, 0)) +
                (COALESCE(Trav_length, 0) * COALESCE(Trav_width, 0) * COALESCE(Trav_thick, 0) * COALESCE(Trav_num, 0))
            ) AS CubicoTotal
            FROM tblmalotes 
            WHERE Carga IS NULL 
            AND Estado IN (3, 4, 5, 6, 7) 
            AND Part_qual = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $qualidade);
    $stmt->execute();
    $stmt->bind_result($cubico);
    $stmt->fetch();
    $stmt->close();
    
    return $cubico ? $cubico : 0;
}

function displayWoodGroups($link, $query) {
    $result = mysqli_query($link, $query);
    
    if ($result && mysqli_num_rows($result) > 0) {
        $groupedMalotes = [];
        
        while ($row = mysqli_fetch_assoc($result)) {
            // Calcula o volume cúbico em mm³
            $cubic_mm = ($row['Part_length'] * $row['Part_width'] * $row['Part_thick'] * $row['Part_num']) +
                    ($row['Trav_length'] * $row['Trav_width'] * $row['Trav_thick'] * $row['Trav_num']);
            // Converte para m³ (1m³ = 1.000.000.000mm³)
            $row['cubic_m'] = $cubic_mm / 1000000000;

            $key = $row['Partsize'] . '|' . $row['Travsize'];
            if (!isset($groupedMalotes[$key])) {
                $groupedMalotes[$key] = [];
            }
            $groupedMalotes[$key][] = $row;
        }
        
        foreach ($groupedMalotes as $key => $malotes) {
            list($partsize, $travsize) = explode('|', $key);
            $row_id = base64_encode(json_encode([
                'Partsize' => $partsize,
                'Travsize' => $travsize,
                'num_rows' => count($malotes),
                'Part_qual' => $malotes[0]['Part_qual']
            ]));
            ?>
            <div class="malote-group">
                <div class="group-header d-flex align-items-start gap-2 text-start">
                    <div class="d-flex align-items-start gap-2">
                        <input type="checkbox" class="select-all align-text-top" 
                            onclick="toggleSelectAll(this)">
                        <span>
                            <span class="selected-count">0</span>/<span class="total-count"><?php echo count($malotes); ?></span>
                        </span>
                        <div class="group-details">
                            <div><b>Medida:</b> <?php echo htmlspecialchars($partsize); ?></div>
                            <?php if ($travsize > 0): ?>
                                <div><b>Trav.:</b> <?php echo htmlspecialchars($travsize); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-toggle bi bi-caret-down-square ms-auto align-text-top" 
                            onclick="toggleGroup(this)"></button>
                </div>
                <div class="group-body" style="display:none;">
                    <table class="table table-striped table-bordered table-hover">
                        <thead>
                            <tr>
                                <th class="text-center">Selec.</th>
                                <th class="text-center">Passaporte</th>
                                <th class="text-center">Madeira</th>
                                <th class="text-center">Travamentos</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($malotes as $malote): 
                                $malote_id = base64_encode(json_encode($malote));
                                $estado = (int)$malote['Estado'];
                                $cor_estado = '';
                                
                                // Verifica se o estado está entre 4 e 7
                                if ($estado >= 4 && $estado <= 7) {
                                    $cor_estado = 'estado-' . $estado;
                                }
                            ?>
                                <tr class="<?= $cor_estado ?>">
                                    <td class="text-center">
                                        <input type="checkbox" name="selected_rows[]" 
                                               value="<?php echo htmlspecialchars($malote_id); ?>">
                                    </td>
                                    <td class="text-center">
                                        <?php echo $malote['Passaporte'] == 0 ? '' : htmlspecialchars($malote['Passaporte']); ?>
                                    </td>
                                    <td class="text-center"><?php echo htmlspecialchars($malote['Partsize']); ?></td>
                                    <td class="text-center">
                                        <?php echo $malote['Travsize'] > 0 ? htmlspecialchars($malote['Travsize']) : ''; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php
        }
    } else {
        echo "<div class='alert alert-info'>Nenhum dado disponível</div>";
    }
}
?>