<?php
// Initialize the session
require_once "config.php";
checkAuth();

// FIX #1: validar/forçar $cargaid a inteiro antes de qualquer uso
$cargaid = filter_var($_GET['carga'] ?? null, FILTER_VALIDATE_INT);
if (!$cargaid || $cargaid <= 0) {
    die("Carga inválida.");
}

// Function to fetch carga data
function fetchCargaData($link, $cargaid) {
    // FIX #2 (suporte): trazer também o campo HT da carga, necessário mais abaixo
    $sql_command = "SELECT Carga, Cliente, descarga, HT FROM tblcargas WHERE CargasID = ?";
    $stmt = mysqli_prepare($link, $sql_command);
    mysqli_stmt_bind_param($stmt, 'i', $cargaid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    return mysqli_fetch_array($result, MYSQLI_ASSOC);
}

// Function to fetch client data
function fetchClientData($link, $clienteid) {
    $sql_cliente = "SELECT Nome FROM tblclientes WHERE ClienteID = ?";
    $stmt = mysqli_prepare($link, $sql_cliente);
    mysqli_stmt_bind_param($stmt, 'i', $clienteid);
    mysqli_stmt_execute($stmt);
    $result_cliente = mysqli_stmt_get_result($stmt);
    return mysqli_fetch_array($result_cliente, MYSQLI_ASSOC);
}

// Function to fetch unload data
function fetchDescargaData($link, $descargaid) {
    $sql_descargas = "SELECT local FROM tbldescargas WHERE DescargasID = ?";
    $stmt = mysqli_prepare($link, $sql_descargas);
    mysqli_stmt_bind_param($stmt, 'i', $descargaid);
    mysqli_stmt_execute($stmt);
    $result_descargas = mysqli_stmt_get_result($stmt);
    return mysqli_fetch_array($result_descargas, MYSQLI_ASSOC);
}

function updateMaloteStatus($link, $cargaid, $estado_malote, $currentTime){
    $sql = "UPDATE tblmalotes SET Estado = ?, shipped_at = ? WHERE Carga = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("isi", $estado_malote, $currentTime, $cargaid);
    $stmt->execute();
    $stmt->close();
}

// Fetch carga e client details
$row = fetchCargaData($link, $cargaid);
$carga = $row["Carga"];
$clienteid = $row["Cliente"];
$descargaid = $row["descarga"];
// FIX #2 (suporte): variável $ht agora vem realmente da carga
$ht = $row["HT"];

// Fetch client details
$cliente = fetchClientData($link, $clienteid)["Nome"];

// Fetch descarga details
$descarga = fetchDescargaData($link, $descargaid)["local"];

// Handle form submission to update carga
if (isset($_POST['terminar'])) {
    $username = isset($_SESSION['username']) ? $_SESSION['username'] : 'Unknown User';
    $currentTime = $load_date = date('Y-m-d H:i:s');
    $estado = 8;

    // Update carga status
    $update_sql = "UPDATE tblcargas SET Loaded_at = ?, Estado = ?, edited_by = ?, edited_at = ?, shipped_by = ?, shipped_at = ? WHERE CargasID = ?";
    $stmt = mysqli_prepare($link, $update_sql);
    mysqli_stmt_bind_param($stmt, 'ssssssi', $load_date, $estado, $username, $currentTime, $username, $currentTime, $cargaid);
    if (mysqli_stmt_execute($stmt)) {
        updateMaloteStatus($link, $cargaid, $estado, $currentTime);
        header("location: tablethome.php#cargas");
        exit; // FIX #5: parar execução imediatamente após o redirect
    } else {
        echo "<div class='alert alert-danger'>Error updating carga: " . mysqli_error($link) . "</div>";
    }
}

// Function to fetch malotes for a carga
function fetchMalotes($link, $cargaid) {
    // FIX #1: prepared statement em vez de interpolação direta na query (SQL Injection)
    $sql = "SELECT * FROM tblmalotes WHERE Carga = ? ORDER BY Passaporte, Partsize, Travsize, MaloteID ASC";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $cargaid);
    mysqli_stmt_execute($stmt);
    return mysqli_stmt_get_result($stmt);
}

// Function to fetch malotes not assigned to a carga (por Part_qual)
function fetchMalotesWithoutCarga($link, $qual) {
    $sql = "SELECT * FROM tblmalotes WHERE Carga IS NULL AND Estado != 0 AND Part_qual = ? ORDER BY Part_length, Part_width, Part_thick, Part_num, Passaporte, MaloteID ASC";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $qual);
    mysqli_stmt_execute($stmt);
    return mysqli_stmt_get_result($stmt);
}

// Mensagem + redirecionamento depois de adicionar/remover malotes
// (padrão Post-Redirect-Get: atualizar a página não repete a operação)
function voltarComMensagem($cargaid, $texto, $tipo = 'success') {
    $_SESSION['mensagem_carga'] = ['texto' => $texto, 'tipo' => $tipo];
    header("Location: tabletloadcarga.php?carga=" . (int) $cargaid . "&painel=1");
    exit;
}

// Handle adding malotes to carga
if (isset($_POST['add_selected_to_carga'])) {
    if (empty($_POST['malotes_to_add'])) {
        voltarComMensagem($cargaid, 'Selecione pelo menos um malote para adicionar à carga.', 'warning');
    }

    $malotes_to_add = $_POST['malotes_to_add'];
    $count = 0;

    // FIX: transação para manter consistência entre Carga e Estado
    mysqli_begin_transaction($link);
    try {
        foreach ($malotes_to_add as $maloteid) {
            // Sanitizar o ID do malote
            $maloteid = filter_var($maloteid, FILTER_VALIDATE_INT);
            if ($maloteid === false || $maloteid <= 0) {
                continue;
            }

            // Atualizar a carga do malote
            $update_malote_sql = "UPDATE tblmalotes SET Carga = ? WHERE MaloteID = ?";
            $stmt = mysqli_prepare($link, $update_malote_sql);
            mysqli_stmt_bind_param($stmt, 'ii', $cargaid, $maloteid);

            if (mysqli_stmt_execute($stmt)) {
                $count++;

                // FIX #2: $ht agora vem de tblcargas.HT (antes era undefined)
                // Se a carga NÃO tem HT ($ht == 0), atualizar estado do malote para 7
                if ($ht == 0) {
                    $update_estado_sql = "UPDATE tblmalotes SET Estado = 7 WHERE MaloteID = ?";
                    $stmt_estado = mysqli_prepare($link, $update_estado_sql);
                    mysqli_stmt_bind_param($stmt_estado, 'i', $maloteid);
                    mysqli_stmt_execute($stmt_estado);
                }
            }
        }
        mysqli_commit($link);
    } catch (Exception $e) {
        mysqli_rollback($link);
        voltarComMensagem($cargaid, 'Erro ao adicionar malotes: ' . $e->getMessage(), 'danger');
    }

    if ($count === 0) {
        voltarComMensagem($cargaid, 'Nenhum malote foi adicionado à carga.', 'warning');
    }
    voltarComMensagem($cargaid, $count . ($count === 1 ? ' malote adicionado' : ' malotes adicionados') . ' à carga.');
}

// Handle removing malotes from carga
if (isset($_POST['remove_selected_from_carga'])) {
    if (empty($_POST['malotes_to_remove'])) {
        voltarComMensagem($cargaid, 'Selecione pelo menos um malote para remover da carga.', 'warning');
    }

    $malotes_to_remove = $_POST['malotes_to_remove'];
    $count = 0;

    mysqli_begin_transaction($link);
    try {
        foreach ($malotes_to_remove as $maloteid) {
            // Sanitizar o ID do malote
            $maloteid = filter_var($maloteid, FILTER_VALIDATE_INT);
            if ($maloteid === false || $maloteid <= 0) {
                continue;
            }

            // Primeiro, verificar se o malote tem passaporte
            $check_passaporte_sql = "SELECT Passaporte FROM tblmalotes WHERE MaloteID = ?";
            $stmt_check = mysqli_prepare($link, $check_passaporte_sql);
            mysqli_stmt_bind_param($stmt_check, 'i', $maloteid);
            mysqli_stmt_execute($stmt_check);
            $result_check = mysqli_stmt_get_result($stmt_check);
            $row_check = mysqli_fetch_assoc($result_check);

            // Remover o malote da carga
            $update_malote_sql = "UPDATE tblmalotes SET Carga = NULL WHERE MaloteID = ?";
            $stmt = mysqli_prepare($link, $update_malote_sql);
            mysqli_stmt_bind_param($stmt, 'i', $maloteid);

            if (mysqli_stmt_execute($stmt)) {
                $count++;

                // Volta a 3 (aguarda HT) só se a carga tem HT e o malote ainda não tem passaporte
                if ($row_check && empty($row_check['Passaporte']) && $ht == 1) {
                    $update_estado_sql = "UPDATE tblmalotes SET Estado = 3 WHERE MaloteID = ?";
                    $stmt_estado = mysqli_prepare($link, $update_estado_sql);
                    mysqli_stmt_bind_param($stmt_estado, 'i', $maloteid);
                    mysqli_stmt_execute($stmt_estado);
                }
            }
        }
        mysqli_commit($link);
    } catch (Exception $e) {
        mysqli_rollback($link);
        voltarComMensagem($cargaid, 'Erro ao remover malotes: ' . $e->getMessage(), 'danger');
    }

    if ($count === 0) {
        voltarComMensagem($cargaid, 'Nenhum malote foi removido da carga.', 'warning');
    }
    voltarComMensagem($cargaid, $count . ($count === 1 ? ' malote removido' : ' malotes removidos') . ' da carga.');
}

// Incluir resumo da carga
require_once "tabletresumoload.php";
$resumo = obter_resumo_carga($link, $cargaid);

// Helper para renderizar um grupo de malotes (evita duplicação do bloco Part_qual 1 / 2)
function renderMalotesGroup($result) {
    $groupedMalotes = [];

    // Agrupar malotes por Partsize e Travsize
    while ($row = mysqli_fetch_assoc($result)) {
        $key = $row['Partsize'] . '|' . $row['Travsize'];
        if (!isset($groupedMalotes[$key])) {
            $groupedMalotes[$key] = [];
        }
        $groupedMalotes[$key][] = $row;
    }

    if (empty($groupedMalotes)) {
        echo '<p class="text-muted">Sem malotes.</p>';
        return;
    }

    // Exibir grupos de malotes
    foreach ($groupedMalotes as $key => $malotes) {
        list($partsize, $travsize) = explode('|', $key);
        echo '<div class="malote-group">';
        echo '<div class="group-header">';
        echo '<label class="group-sel"><input type="checkbox" class="select-all"> <span>Todos (' . count($malotes) . ')</span></label>';
        echo '<div class="group-details"><b>Medida:</b> ' . htmlspecialchars($partsize);
        if ($travsize > 0) {
            echo ' &nbsp; <b>Trav.:</b> ' . htmlspecialchars($travsize);
        }
        echo '</div>';
        echo '<button type="button" class="btn btn-outline-secondary btn-toggle" aria-label="Mostrar/ocultar malotes"><i class="bi bi-caret-down-square"></i></button>';
        echo '</div>';
        echo '<div class="group-body" style="display:none;">';
        echo '<table class="table table-sm mb-0">';
        echo '<thead><tr><th></th><th>Passaporte</th><th>Madeira</th><th>Travamentos</th></tr></thead>';
        echo '<tbody>';
        foreach ($malotes as $malote) {
            echo '<tr class="linha-malote">';
            echo '<td><input type="checkbox" name="malotes_to_add[]" value="' . (int) $malote['MaloteID'] . '"></td>';
            echo '<td>' . ($malote['Passaporte'] == 0 ? '' : htmlspecialchars($malote['Passaporte'])) . '</td>';
            echo '<td>' . htmlspecialchars($malote['Partsize']) . '</td>';
            echo '<td>' . ($malote['Travsize'] > 0 ? htmlspecialchars($malote['Travsize']) : '') . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div></div>';
    }
}

// Mensagem deixada pela operação anterior (adicionar/remover)
$mensagemCarga = $_SESSION['mensagem_carga'] ?? null;
unset($_SESSION['mensagem_carga']);
$painelAberto = isset($_GET['painel']);
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'tabletheader.php'; ?>
    <title>Carregar carga <?php echo htmlspecialchars($carga); ?></title>
</head>
<body>
    <?php include 'tabletmenu.php'; ?>

    <div class="carga-pagina">
        <?php if ($mensagemCarga): ?>
            <div class="alert alert-<?php echo htmlspecialchars($mensagemCarga['tipo']); ?>" role="alert">
                <?php echo htmlspecialchars($mensagemCarga['texto']); ?>
            </div>
        <?php endif; ?>

        <div class="carga-cabecalho">
            <div><span class="rot">Carga</span><strong><?php echo htmlspecialchars($carga); ?></strong></div>
            <div><span class="rot">Cliente</span><strong><?php echo htmlspecialchars($cliente); ?></strong></div>
            <div><span class="rot">Local de descarga</span><strong><?php echo htmlspecialchars($descarga); ?></strong></div>
        </div>

        <div class="carga-resumo">
            <!-- Renderizar resumo da carga -->
            <?= $resumo ?>
        </div>

        <div class="carga-acoes">
            <button type="button" class="btn btn-info btn-lg" id="btnPainel">
                <i class="bi bi-arrow-left-right"></i> Adicionar / Remover malotes
            </button>
            <button type="button" class="btn btn-success btn-lg" data-bs-toggle="modal" data-bs-target="#modalTerminar">
                <i class="bi bi-truck"></i> Terminar carga
            </button>
        </div>

        <section class="painel-malotes" id="malotesAddSection" style="display:none;">
            <div class="painel-col">
                <h2>Madeira sem cliente <small>1.ª qualidade</small></h2>
                <form method="POST">
                    <?php renderMalotesGroup(fetchMalotesWithoutCarga($link, 1)); ?>
                    <button type="submit" name="add_selected_to_carga" class="btn btn-primary btn-lg w-100 btn-acao" data-rotulo="Adicionar à carga" disabled>
                        <i class="bi bi-plus-circle"></i> <span class="rotulo">Adicionar à carga</span>
                    </button>
                </form>
            </div>
            <div class="painel-col">
                <h2>Madeira sem cliente <small>2.ª qualidade</small></h2>
                <form method="POST">
                    <?php renderMalotesGroup(fetchMalotesWithoutCarga($link, 2)); ?>
                    <button type="submit" name="add_selected_to_carga" class="btn btn-primary btn-lg w-100 btn-acao" data-rotulo="Adicionar à carga" disabled>
                        <i class="bi bi-plus-circle"></i> <span class="rotulo">Adicionar à carga</span>
                    </button>
                </form>
            </div>
            <div class="painel-col">
                <h2>Malotes na carga</h2>
                <form method="POST">
                    <div class="malote-group">
                        <div class="group-header">
                            <label class="group-sel"><input type="checkbox" class="select-all-tabela"> <span>Todos</span></label>
                        </div>
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th></th>
                                    <th>Passaporte</th>
                                    <th>Madeira</th>
                                    <th>Travamentos</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                    $result = fetchMalotes($link, $cargaid);
                                    if (mysqli_num_rows($result) > 0) {
                                        while ($row = mysqli_fetch_array($result, MYSQLI_ASSOC)) {
                                            $maloteid = $row["MaloteID"];
                                            $passaporte = $row["Passaporte"] == 0 ? "" : $row["Passaporte"];
                                            $partsize = $row["Partsize"];
                                            $travsize = $row["Travsize"];
                                ?>
                                <tr class="linha-malote">
                                    <td><input type="checkbox" name="malotes_to_remove[]" value="<?php echo (int) $maloteid; ?>"></td>
                                    <td><?php echo htmlspecialchars($passaporte); ?></td>
                                    <td><?php echo htmlspecialchars($partsize); ?></td>
                                    <td><?php echo ($travsize > 0 ? htmlspecialchars($travsize) : ""); ?></td>
                                </tr>
                                <?php }} ?>
                            </tbody>
                        </table>
                    </div>
                    <button type="submit" name="remove_selected_from_carga" class="btn btn-danger btn-lg w-100 btn-acao" data-rotulo="Remover da carga" disabled>
                        <i class="bi bi-dash-circle"></i> <span class="rotulo">Remover da carga</span>
                    </button>
                </form>
            </div>
        </section>
    </div>

    <!-- Confirmação: terminar a carga não se desfaz, por isso pede confirmação -->
    <div class="modal fade" id="modalTerminar" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post">
                    <div class="modal-header">
                        <h5 class="modal-title">Terminar carga</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="fs-4 mb-0">A carga <strong><?php echo htmlspecialchars($carga); ?></strong> (<?php echo htmlspecialchars($cliente); ?>) já está carregada?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-lg" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" name="terminar" class="btn btn-success btn-lg">Sim, terminar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

<script>
    (function () {
        var painel = document.getElementById('malotesAddSection');

        function mostrarPainel(mostrar) {
            painel.style.display = mostrar ? 'grid' : 'none';
        }
        document.getElementById('btnPainel').addEventListener('click', function () {
            mostrarPainel(painel.style.display === 'none');
        });
        <?php if ($painelAberto): ?>
        mostrarPainel(true);
        painel.scrollIntoView({ block: 'start' });
        <?php endif; ?>

        // Botão de cada formulário: mostra quantos estão selecionados e só fica ativo com pelo menos um
        function atualizarBotao(form) {
            var btn = form.querySelector('.btn-acao');
            var n = form.querySelectorAll('input[type="checkbox"][name]:checked').length;
            btn.disabled = n === 0;
            btn.querySelector('.rotulo').textContent = btn.dataset.rotulo + (n > 0 ? ' (' + n + ')' : '');
        }

        // Expandir/recolher um grupo (tocar em qualquer ponto do cabeçalho, exceto na caixa "Todos")
        document.querySelectorAll('.malote-group .group-header').forEach(function (cab) {
            var corpo = cab.nextElementSibling;
            if (!corpo || !corpo.classList.contains('group-body')) return;
            cab.addEventListener('click', function (e) {
                if (e.target.closest('.group-sel')) return;
                var aberto = corpo.style.display !== 'none';
                corpo.style.display = aberto ? 'none' : 'block';
                var ic = cab.querySelector('.btn-toggle i');
                ic.className = aberto ? 'bi bi-caret-down-square' : 'bi bi-caret-up-square';
            });
        });

        // "Todos" de um grupo (cartão de madeira sem cliente)
        document.querySelectorAll('.select-all').forEach(function (todos) {
            todos.addEventListener('change', function () {
                var corpo = todos.closest('.group-header').nextElementSibling;
                corpo.querySelectorAll('input[type="checkbox"]').forEach(function (cb) { cb.checked = todos.checked; });
                atualizarBotao(todos.closest('form'));
            });
        });
        // "Todos" da tabela de malotes na carga
        document.querySelectorAll('.select-all-tabela').forEach(function (todos) {
            todos.addEventListener('change', function () {
                var f = todos.closest('form');
                f.querySelectorAll('input[name="malotes_to_remove[]"]').forEach(function (cb) { cb.checked = todos.checked; });
                atualizarBotao(f);
            });
        });

        // Tocar em qualquer ponto da linha marca/desmarca o malote (a caixa sozinha é pequena para o dedo)
        document.querySelectorAll('tr.linha-malote').forEach(function (tr) {
            tr.addEventListener('click', function (e) {
                if (e.target.matches('input[type="checkbox"]')) return;   // já trata o próprio clique
                var cb = tr.querySelector('input[type="checkbox"]');
                cb.checked = !cb.checked;
                cb.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });
        document.querySelectorAll('.painel-malotes form').forEach(function (f) {
            f.addEventListener('change', function () { atualizarBotao(f); });
        });
    })();
</script>
</body>
</html>
