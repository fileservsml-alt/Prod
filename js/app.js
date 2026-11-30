$(document).ready(function () {
    // Fetch table data
    fetch();

    // Handle edit button click
    $(document).on('click', '.editbutton', function () {
        const row = $(this).closest('tr');
        toggleEditMode(row, true);
    });

    $(document).on('click', '.deletebutton', function () {
        const row = $(this).closest('tr');
        const tbl_maloteid = row.attr('tbl_maloteid');
    
        if (confirm("Tem a certeza que quer anular este malote?")) {
            $.ajax({
                method: 'POST',
                url: 'deletetabelamalotes.php',
                data: { MaloteID: tbl_maloteid },
                dataType: 'json',
                success: function (response) {
                    if (response.error) {
                        showAlert('danger', response.message);
                    } else {
                        showAlert('success', response.message);
                        row.fadeOut(400, function() {
                            $(this).remove();
                            updateTotals();
                        });
                    }
                },
                error: function (xhr, status, error) {
                    showAlert('danger', `Erro ao deletar: ${error}<br>${xhr.responseText}`);
                }
            });
        }
    });

    // Handle save button click
    $(document).on('click', '.savebutton', function () {
        const row = $(this).closest('tr');
        const tbl_maloteid = row.attr('tbl_maloteid');
        
        console.log("Preparando para salvar malote ID:", tbl_maloteid); // Debug
        
        // Validação básica dos dados
        const quantidade = parseInt(row.find('.editInput.tbl_quantidade').val());
        if (isNaN(quantidade)) {
            showAlert('danger', 'Quantidade inválida');
            return;
        }
    
        // Preparação dos dados - adicione console.log para debug
        const formData = {
            MaloteID: tbl_maloteid,
            quantidade: quantidade,
            segunda: row.find('select.tbl_segunda').val(),
            maxsegunda: parseInt(row.find('.editInput.tbl_maxsegunda').val()) || 0,
            part_num: parseInt(row.find('.editInput.tbl_part_num').val()) || 0,
            part_length: parseInt(row.find('.editInput.tbl_part_length').val()) || 0,
            part_width: parseInt(row.find('.editInput.tbl_part_width').val()) || 0,
            part_thick: parseInt(row.find('.editInput.tbl_part_thick').val()) || 0,
            trav_qual: parseInt(row.find('select.tbl_trav_qual').val()) || 0,
            trav_num: parseInt(row.find('.editInput.tbl_trav_num').val()) || 0,
            trav_length: parseInt(row.find('.editInput.tbl_trav_length').val()) || 0,
            trav_width: parseInt(row.find('.editInput.tbl_trav_width').val()) || 0,
            trav_thick: parseInt(row.find('.editInput.tbl_trav_thick').val()) || 0,
            peso: parseFloat(row.find('.editInput.tbl_peso').val()) || 0,
            cubico: parseFloat(row.find('.editInput.tbl_cubico').val())
        };
    
        console.log("Dados a serem enviados:", formData); // Debug
        
        $.ajax({
            method: 'POST',
            url: 'edittabelamalotes.php',
            data: formData,
            dataType: 'json',
            success: function (response) {
                console.log("Resposta do servidor:", response); // Debug
                if (response.error) {
                    showAlert('danger', response.message);
                } else {
                    showAlert('success', response.message);
                    updateRowAfterSave(row, response.malote);
                    updateTotals();
                }
            },
            error: function (xhr, status, error) {
                console.error("Erro na requisição AJAX:", error, xhr.responseText); // Debug
                showAlert('danger', `Erro ao salvar: ${error}<br>${xhr.responseText}`);
            }
        });
    });

    $('#clearMsg').click(function () {
        $('#response').hide();
    });
});

function fetch() {
    const nprodid = $('#filtroNprod').data('nprod');
    $.ajax({
        method: 'GET',
        url: `fetchtabelamalotes.php?nprod=${nprodid}`,
        success: function (response) {
            $('#tbody').html(response);
            updateTotals();
            // Atualiza a exibição de Sim/Não após carregar
            formatSegundaColumn();
        },
        error: function (xhr, status, error) {
            showAlert('danger', `Erro ao carregar dados: ${error}`);
        }
    });
}

function updateRowAfterSave(row, data) {
    console.log("Atualizando linha com dados:", data); // Debug
    
    // Atualiza valores visíveis
    row.find('.editValue.tbl_quantidade').text(data.Qty);
    row.find('.editValue.tbl_segunda').text(data.segunda ? 'Sim' : 'Não');
    row.find('.editValue.tbl_maxsegunda').text(data.maxsegunda || '0');
    row.find('.editValue.tbl_part_num').text(data.Part_num || '0');
    row.find('.editValue.tbl_part_length').text(data.Part_length);
    row.find('.editValue.tbl_part_width').text(data.Part_width);
    row.find('.editValue.tbl_part_thick').text(data.Part_thick);
    row.find('.editValue.tbl_trav_qual').text(data.Trav_qual || '0');
    row.find('.editValue.tbl_trav_num').text(data.Trav_num || '0');
    row.find('.editValue.tbl_trav_length').text(data.Trav_length || '0');
    row.find('.editValue.tbl_trav_width').text(data.Trav_width || '0');
    row.find('.editValue.tbl_trav_thick').text(data.Trav_thick || '0');
    row.find('.editValue.tbl_peso').text(data.peso || '0');

    // Atualiza o valor cúbico (convertendo de mm³ para m³ e formatando)
    const cubicoTotal = (data.cubico / 1000000000).toFixed(3);
    row.find('td:nth-last-child(2)').text(cubicoTotal);

    toggleEditMode(row, false);
}

function formatSegundaColumn() {
    $('#tbody tr').each(function() {
        const segundaValue = $(this).find('.editValue.tbl_segunda').text();
        $(this).find('.editValue.tbl_segunda').text(segundaValue === '1' ? 'Sim' : 'Não');
    });
}

function updateTotals() {
    let totalPeso = 0;
    let totalCubico = 0;
    
    $('#tbody tr').each(function() {
        const qty = parseFloat($(this).find('.editValue.tbl_quantidade').text()) || 0;
        const peso = parseFloat($(this).find('.editValue.tbl_peso').text()) || 0;
        const cubico = parseFloat($(this).find('.editValue.tbl_cubico').text()) || 0;
        
        totalPeso += qty * peso;
        totalCubico += cubico;
    });
    
    $('#total_peso').text(Math.floor(totalPeso));
    $('#total_cubico').text(totalCubico.toFixed(3));
}

function toggleEditMode(row, isEditing) {
    row.find('.editValue').toggle(!isEditing);
    row.find('.editInput, select').toggle(isEditing);
    row.find('.editbutton').toggle(!isEditing);
    row.find('.savebutton, .deletebutton').toggle(isEditing);
}

function showAlert(type, message) {
    const alert = $('#response');
    alert.removeClass('alert-success alert-danger')
         .addClass(`alert-${type}`)
         .html(`<span id="message">${message}</span>`)
         .show()
         .delay(5000)
         .fadeOut();
}