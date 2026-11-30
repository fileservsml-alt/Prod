<?php
require_once "config.php";
checkAuth();

// Função para buscar todos os lotes disponíveis
function fetchAllLotes($link) {
    $sql = "SELECT LoteID, Lote, Estufa, Data FROM tbllotes WHERE Estado = 1 ORDER BY Data DESC, LoteID DESC";
    $stmt = $link->prepare($sql);
    $stmt->execute();
    return $stmt->get_result();
}

// Função para buscar os dados de um lote específico
function fetchLoteData($link, $loteid) {
    $sql = "SELECT * FROM tbllotes WHERE LoteID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $loteid);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_assoc();
}

// Função para buscar os malotes agrupados por Carga e Medida
function fetchGroupedMalotes($link, $loteid) {
    $sql = "
        SELECT 
            COALESCE(c.Carga, 'Sem Carga') AS DescricaoCarga,
            cli.Codigo AS CodigoCliente,
            m.Partsize,
            m.Travsize,
            m.Part_qual, m.Part_length, m.Part_width, m.Part_thick,
            m.Trav_qual, m.Trav_length, m.Trav_width, m.Trav_thick,
            COUNT(m.MaloteID) AS CountMalotes,
            GROUP_CONCAT(m.MaloteID ORDER BY m.Ordem) AS MaloteIDs
        FROM tblmalotes m
        LEFT JOIN tblcargas c ON m.Carga = c.CargasID
        LEFT JOIN tblclientes cli ON c.Cliente = cli.ClienteID
        WHERE m.Lote = ?
        GROUP BY COALESCE(m.Carga, 'Sem Carga'), m.Partsize, m.Travsize,
                 m.Part_qual, m.Part_length, m.Part_width, m.Part_thick,
                 m.Trav_qual, m.Trav_length, m.Trav_width, m.Trav_thick
        ORDER BY
            CASE WHEN c.CargasID IS NULL THEN 0 ELSE 1 END,
            CASE WHEN c.CargasID IS NULL THEN m.Part_qual ELSE NULL END,
            CASE WHEN c.CargasID IS NULL THEN m.Part_length ELSE NULL END,
            CASE WHEN c.CargasID IS NULL THEN m.Part_width ELSE NULL END,
            CASE WHEN c.CargasID IS NULL THEN m.Part_thick ELSE NULL END,
            CASE WHEN c.CargasID IS NULL THEN m.Trav_qual ELSE NULL END,
            CASE WHEN c.CargasID IS NULL THEN m.Trav_length ELSE NULL END,
            CASE WHEN c.CargasID IS NULL THEN m.Trav_width ELSE NULL END,
            CASE WHEN c.CargasID IS NULL THEN m.Trav_thick ELSE NULL END,
            MIN(m.Ordem)
    ";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $loteid);
    $stmt->execute();
    return $stmt->get_result();
}

function malotesNoLote($link, $loteid){
    $sql = "SELECT COUNT(MaloteID) as total, COUNT(Passaporte) AS passaportes FROM tblmalotes WHERE Lote = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $loteid);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    
    return [
        'total' => $row['total'] ?? 0,
        'passaportes' => $row['passaportes'] ?? 0
    ];
}

// Verifica se foi selecionado um lote
$loteid = isset($_GET['loteid']) ? intval($_GET['loteid']) : null;

// Busca todos os lotes para o dropdown
$all_lotes = fetchAllLotes($link);
$malotes_info = $loteid ? malotesNoLote($link, $loteid) : ['total' => 0, 'passaportes' => 0];
$malotesnolote = $malotes_info['total'];
$passaportes = $malotes_info['passaportes'];

// Se um lote foi selecionado, busca seus dados
if ($loteid) {
    $row_lote = fetchLoteData($link, $loteid);
    $malotes = fetchGroupedMalotes($link, $loteid);

    $lote = $row_lote['Lote'] ?? 'N/A';
    $estufa = $row_lote['Estufa'] ?? 'N/A';
    $data = $row_lote['Data'] ?? 'N/A';

    // Busca o próximo número de passaporte disponível
    $sql_next_passaporte = "SELECT MAX(passaporte) AS max_passaporte FROM tblmalotes";
    $stmt_next_passaporte = $link->prepare($sql_next_passaporte);
    $stmt_next_passaporte->execute();
    $result_next_passaporte = $stmt_next_passaporte->get_result();
    $row_next_passaporte = $result_next_passaporte->fetch_assoc();
    $next_passaporte = ($row_next_passaporte['max_passaporte'] !== null) ? $row_next_passaporte['max_passaporte'] + 1 : 1;
}

// Atualiza a ordem dos grupos e atribui valores sequenciais na coluna `passaporte`
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order'])) {

    $loteid = isset($_POST['loteid']) ? intval($_POST['loteid']) : null;
    if (!$loteid) {
        die("LoteID não especificado.");
    }

    // Get current passport count for this lote
    $malotes_info = malotesNoLote($link, $loteid);
    if ($malotes_info['passaportes'] != 0) {
        die("Há malotes no lote que já têm passaporte.");
    }

    $groupOrder = json_decode($_POST['group_order'], true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        die("Erro ao decodificar os dados enviados.");
    }

    if (empty($groupOrder)) {
        die("Nenhum grupo foi enviado.");
    }

    try {
        $link->begin_transaction();
        $sql = "SELECT MAX(passaporte) AS max_passaporte FROM tblmalotes";
        $stmt = $link->prepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $nextPassaporte = ($row['max_passaporte'] !== null) ? $row['max_passaporte'] + 1 : 1;

        $username = $_SESSION['username'] ?? 'Unknown User';
        $currenttime = date('Y-m-d H:i:s');

        $currentPosition = 1;
        foreach ($groupOrder as $group) {
            $maloteIDs = explode(',', $group['MaloteIDs']);
            foreach ($maloteIDs as $maloteID) {
                if (!ctype_digit($maloteID)) {
                    throw new Exception("ID de malote inválido.");
                }

                $sql = "UPDATE tblmalotes SET Ordem = ?, passaporte = ?, Estado = 4, edited_at = ?, edited_by = ? WHERE MaloteID = ?";
                $stmt = $link->prepare($sql);
                $stmt->bind_param('iissi', $currentPosition, $nextPassaporte, $currenttime, $username, $maloteID);
                $stmt->execute();

                $currentPosition++;
                $nextPassaporte++;
            }
        }

        // Atualiza o estado do lote para 2 (passaportes atribuídos)
        $sql_lote = "UPDATE tbllotes SET Estado = 2 WHERE LoteID = ?";
        $stmt_lote = $link->prepare($sql_lote);
        $stmt_lote->bind_param('i', $loteid);
        $stmt_lote->execute();

        if ($link->commit()) {
            header("location: editarlote.php?loteid=$loteid");
            exit;
        }
    } catch (Exception $e) {
        $link->rollback();
        die("Erro: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        .group-item {
            background: #cecebf;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
            padding: 10px;
            margin-bottom: 10px;
            border-radius: 5px;
            cursor: move;
            display: flex;
            align-items: center;
            transition: background 0.3s ease;
        }
        .group-item.ordered {
            background: #d4edda;
            border-left: 4px solid #28a745;
            font-weight: bold;
        }
        .ui-state-highlight {
            height: 50px;
            background: var(--fundo);
            border: 1px dashed var(--borda);
            margin-bottom: 10px;
        }
        .group-details {
            flex-grow: 1;
        }
        .split-count, .split-group {
            margin-left: 10px;
        }
        .passaporte-range {
            font-weight: bold;
            margin-left: 10px;
        }
        .lote-selector {
            margin-bottom: 20px;
            padding: 15px;
            background: var(--superficie-2);
            border-radius: 5px;
        }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="loteid" value="<?php echo htmlspecialchars($loteid ?? ''); ?>">
        
        <div class="container">
            <div class="lote-selector">
                <h4>Selecione o Lote</h4>
                <div class="row">
                    <div class="col-md-8">
                        <select id="lote_selection" class="form-control select2">
                            <option value="">-- Selecione um Lote --</option>
                            <?php while ($lote_row = $all_lotes->fetch_assoc()): ?>
                                <option value="<?php echo $lote_row['LoteID']; ?>"
                                    <?php echo ($loteid == $lote_row['LoteID']) ? 'selected' : ''; ?>>
                                    Lote <?php echo htmlspecialchars($lote_row['Lote']); ?> - 
                                    Estufa <?php echo htmlspecialchars($lote_row['Estufa']); ?> - 
                                    <?php echo htmlspecialchars($lote_row['Data']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <a href="?loteid=<?php echo htmlspecialchars($loteid ?? ''); ?>" 
                           class="btn btn-primary" id="view_lote_btn">
                            Visualizar Lote
                        </a>
                    </div>
                </div>
            </div>

            <?php if ($loteid): ?>
                <h2 class="mb-4">
                    <?php echo htmlspecialchars("{$malotesnolote} Malotes no Lote {$lote}/{$estufa} de {$data}"); ?>
                </h2>
                <?php if ($passaportes > 0): ?>
                    <div class="alert alert-warning">
                        Atenção: Este lote já possui <?php echo $passaportes; ?> malotes com passaporte atribuído.
                    </div>
                <?php endif; ?>
                <ul id="group_list" class="list-unstyled">
                    <?php if ($malotes->num_rows > 0): ?>
                        <?php while ($row = $malotes->fetch_assoc()): ?>
                            <li class="group-item d-flex align-items-center" data-malote-ids="<?php echo htmlspecialchars($row['MaloteIDs']); ?>">
                                <div class="flex-grow-1">
                                    <?php echo htmlspecialchars($row['CountMalotes']); ?> - 
                                    <?php echo htmlspecialchars($row['CodigoCliente'] . ' - ' . $row['DescricaoCarga']); ?> - 
                                    <?php echo htmlspecialchars($row['Partsize']); ?> / <?php echo htmlspecialchars($row['Travsize']); ?>
                                    <span class="passaporte-range"></span>
                                </div>
                                <input type="number" class="split-count form-control mx-2" style="width: 70px;" min="1" max="<?php echo htmlspecialchars($row['CountMalotes'] - 1); ?>">
                                <button type="button" class="split-group btn btn-warning">Separar</button>
                            </li>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="alert alert-danger">A Lista está vazia.</div>
                    <?php endif; ?>
                </ul>
                <button type="submit" name="update_order" class="btn btn-primary" <?php echo $passaportes > 0 ? 'disabled' : ''; ?>>Atribuir Passaportes</button>
                <?php if ($passaportes > 0): ?>
                    <div class="alert alert-info mt-3">
                        Não é possível atribuir passaportes novamente pois alguns já foram atribuídos.
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="alert alert-info">Selecione um lote para visualizar e atribuir passaportes.</div>
            <?php endif; ?>
        </div>
    </form>

    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        const nextPassaporte = <?php echo (int)($next_passaporte ?? 1); ?>;

        function updatePassaportePreview() {
            let nextPassaporteLocal = nextPassaporte;

            // Remove a classe de ordenação de todos os itens
            $("#group_list .group-item").removeClass('ordered');

            // Verifica quais itens foram movidos (posição atual != posição inicial)
            $("#group_list .group-item").each(function(index) {
                let maloteIDsStr = $(this).attr('data-malote-ids') || $(this).data('malote-ids') || '';
                let maloteIDs = maloteIDsStr.toString().split(',').filter(id => id.trim() !== '');
                
                let countMalotes = maloteIDs.length;
                let passaporteInicial = nextPassaporteLocal;
                let passaporteFinal = nextPassaporteLocal + countMalotes - 1;

                $(this).find(".passaporte-range").text(` - ${passaporteInicial}-${passaporteFinal}`);
                nextPassaporteLocal = passaporteFinal + 1;

                if ($(this).attr('data-was-moved') === 'true') {
                    $(this).addClass('ordered');
                }
            });
        }

        $(document).ready(function() {
            // Inicializa o select2 para o dropdown de lotes
            $('.select2').select2({
                placeholder: "Selecione um Lote",
                width: '100%'
            });

            // Atualiza o link do botão quando o lote selecionado muda
            $('#lote_selection').on('change', function() {
                const loteid = $(this).val();
                $('#view_lote_btn').attr('href', '?loteid=' + loteid);
                $('input[name="loteid"]').val(loteid);
            });

            // Inicializa o preview ao carregar a página (se houver lote selecionado)
            <?php if ($loteid): ?>
                updatePassaportePreview();
            <?php endif; ?>

            // Configura o sortable
            $("#group_list").sortable({
                placeholder: "ui-state-highlight",
                start: function(event, ui) {
                    ui.item.attr('data-being-moved', 'true');
                },
                update: function() {
                    $("#group_list .group-item").each(function() {
                        if ($(this).attr('data-being-moved') === 'true') {
                            $(this).attr('data-was-moved', 'true');
                            $(this).removeAttr('data-being-moved');
                        }
                    });
                    updatePassaportePreview();
                }
            });

            // Configura o evento de separação
            $("#group_list").on("click", ".split-group", function() {
                let groupItem = $(this).closest(".group-item");
                let maloteIDsStr = groupItem.attr('data-malote-ids') || groupItem.data('malote-ids') || '';
                let maloteIDs = maloteIDsStr.toString().split(',').filter(id => id.trim() !== '');
                
                let splitCount = parseInt(groupItem.find(".split-count").val());

                if (isNaN(splitCount) || splitCount <= 0 || splitCount >= maloteIDs.length) {
                    alert("Informe um número válido para divisão.");
                    return;
                }

                let newGroupIDs = maloteIDs.splice(0, splitCount);
                groupItem.attr('data-malote-ids', maloteIDs.join(","));

                let groupDetails = groupItem.find("> div").first().text().split(" - ");
                let groupDescription = groupDetails.slice(1).join(" - ");
                groupItem.find("> div").first().text(`${maloteIDs.length} - ${groupDescription}`);

                let newGroup = $("<li>").addClass("group-item").attr("data-malote-ids", newGroupIDs.join(","))
                    .html(`
                        <div class="flex-grow-1">${newGroupIDs.length} - ${groupDescription} <span class="passaporte-range"></span></div>
                        <input type="number" class="split-count form-control mx-2" style="width: 70px;" min="1" max="${newGroupIDs.length - 1}">
                        <button type="button" class="split-group btn btn-warning">Separar</button>
                    `);

                groupItem.after(newGroup);
                groupItem.find(".split-count").val("");

                updatePassaportePreview();
            });

            // Envia a ordem dos grupos ao submeter o formulário
            $("form").on("submit", function() {
                let groupOrder = [];
                $("#group_list .group-item").each(function(index) {
                    let maloteIDs = $(this).attr('data-malote-ids') || $(this).data('malote-ids') || '';
                    groupOrder.push({ 
                        Ordem: index + 1, 
                        MaloteIDs: maloteIDs.toString() 
                    });
                });

                $("<input>").attr({ 
                    type: "hidden", 
                    name: "group_order", 
                    value: JSON.stringify(groupOrder) 
                }).appendTo("form");
            });
        });
    </script>
</body>
</html>