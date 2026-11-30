<?php
require_once "config.php";
require_once "functions.php";
checkAuth();

// Função para alterar estado da carga
function changeCargaState($link, $cargasid, $newState, $username, $currentTime) {
    $sql = "UPDATE tblcargas SET Estado = ?, Edited_by = ?, Edited_at = ? WHERE CargasID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("issi", $newState, $username, $currentTime, $cargasid);
    $result = $stmt->execute();
    $stmt->close();
    
    if ($newState == 7 && $result) {
        $stmt_malotes = $link->prepare("UPDATE tblmalotes SET Estado = ? WHERE Carga = ?");
        $stmt_malotes->bind_param("ii", $newState, $cargasid);
        $stmt_malotes->execute();
        $stmt_malotes->close();
    }
    
    return $result;
}

function loaded($link, $estado, $loadedDate, $username, $currentTime, $cargasid){
    $sql = "UPDATE tblcargas SET Estado = ?, Loaded_at = ?, Edited_by = ?, Edited_at = ?, shipped_by = ?, shipped_at = ? WHERE CargasID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("isssssi", $estado, $loadedDate, $username, $currentTime, $username, $loadedDate, $cargasid);
    return $stmt->execute();
}

function cancelLoad($link, $estado, $username, $currentTime, $cargasid){
    $sql = "UPDATE tblcargas SET Carga = NULL, Estado = ?, canceled_by = ?, canceled_at = ? WHERE CargasID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("issi", $estado, $username, $currentTime, $cargasid);
    return $stmt->execute();
}

function cancelNprod($link, $estado, $username, $currentTime, $nprod){
    $sql = "UPDATE tblnprod SET Estado = ?, canceled_by = ?, canceled_at = ? WHERE NprodID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("issi", $estado, $username, $currentTime, $nprod);
    return $stmt->execute();
}

function removeMalotesFromLoad($link, $cargasid){
    $sql = "UPDATE tblmalotes SET Carga = NULL WHERE Carga = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $cargasid);
    return $stmt->execute();
}

function updateMaloteStatus($link, $cargaid, $estado_malote, $currentTime){
    $sql = "UPDATE tblmalotes SET Estado = ?, shipped_at = ? WHERE Carga = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("isi", $estado_malote, $currentTime, $cargaid);
    return $stmt->execute();
}

function returnToProduction($link, $cargasid, $username, $currentTime) {
    $link->begin_transaction();
    
    try {
        $sql1 = "UPDATE tblcargas 
                SET Estado = 2, 
                    Edited_by = ?, 
                    Edited_at = ? 
                WHERE CargasID = ?";
        $stmt1 = $link->prepare($sql1);
        $stmt1->bind_param("ssi", $username, $currentTime, $cargasid);
        $stmt1->execute();
        
        $sql2 = "SELECT Nprod FROM tblcargas WHERE CargasID = ?";
        $stmt2 = $link->prepare($sql2);
        $stmt2->bind_param("i", $cargasid);
        $stmt2->execute();
        $result = $stmt2->get_result();
        $nprodData = $result->fetch_assoc();
        $stmt2->close();
        
        if (!$nprodData) {
            throw new Exception("Nprod não encontrada para esta carga");
        }
        
        $nprodid = $nprodData['Nprod'];
        
        $sql3 = "UPDATE tblnprod 
                SET Estado = 2, 
                    Edited_by = ?, 
                    Edited_at = ? 
                WHERE NprodID = ?";
        $stmt3 = $link->prepare($sql3);
        $stmt3->bind_param("ssi", $username, $currentTime, $nprodid);
        $stmt3->execute();
        
        $sql4 = "SELECT maloteID 
                FROM tblmalotesnprod 
                WHERE Nprod = ? AND completa = 1
                ORDER BY Edited_at DESC 
                LIMIT 1";
        $stmt4 = $link->prepare($sql4);
        $stmt4->bind_param("i", $nprodid);
        $stmt4->execute();
        $result4 = $stmt4->get_result();
        $medida = $result4->fetch_assoc();
        $stmt4->close();
        
        if ($medida) {
            $sql5 = "UPDATE tblmalotesnprod 
                    SET completa = 0 
                    WHERE maloteID = ?";
            $stmt5 = $link->prepare($sql5);
            $stmt5->bind_param("i", $medida['maloteID']);
            $stmt5->execute();
            $stmt5->close();
        }
        
        $link->commit();
        return true;
        
    } catch (Exception $e) {
        $link->rollback();
        error_log("Erro em returnToProduction: " . $e->getMessage());
        return false;
    }
}

// Processamento POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
    
    // Avançar estado
    if (isset($_POST['next_state'])) {
        $cargasid = filter_input(INPUT_POST, 'cargasid', FILTER_VALIDATE_INT);
        $newState = filter_input(INPUT_POST, 'new_state', FILTER_VALIDATE_INT);
        
        if ($cargasid && $newState) {
            if (changeCargaState($link, $cargasid, $newState, $username, $currentTime)) {
                echo '<script>window.location.href = "mainmenu.php";</script>';
                exit;
            }
        }
    }
    
    // Voltar estado
    if (isset($_POST['prev_state'])) {
        $cargasid = filter_input(INPUT_POST, 'cargasid', FILTER_VALIDATE_INT);
        $newState = filter_input(INPUT_POST, 'new_state', FILTER_VALIDATE_INT);
        
        if ($cargasid && $newState) {
            if (changeCargaState($link, $cargasid, $newState, $username, $currentTime)) {
                echo '<script>window.location.href = "mainmenu.php";</script>';
                exit;
            }
        }
    }
    
    // Despachar carga
    if (isset($_POST['saveload'])) {
        $cargasid = filter_input(INPUT_POST, 'cargasid', FILTER_VALIDATE_INT);
        $loadedDate = filter_input(INPUT_POST, 'loaded', FILTER_SANITIZE_STRING);
        
        if ($cargasid && $loadedDate) {
            if (loaded($link, 8, $loadedDate, $username, $currentTime, $cargasid) &&
                updateMaloteStatus($link, $cargasid, 8, $currentTime)) {
                echo '<script>window.location.href = "mainmenu.php";</script>';
                exit;
            }
        }
    }
    
    // Cancelar carga
    if (isset($_POST['savecancelcarga'])) {
        $cargasid = filter_input(INPUT_POST, 'cargasid', FILTER_VALIDATE_INT);
        
        if ($cargasid) {
            $sql = "SELECT Nprod FROM tblcargas WHERE CargasID = ?";
            $stmt = $link->prepare($sql);
            $stmt->bind_param("i", $cargasid);
            $stmt->execute();
            $result = $stmt->get_result();
            $cargaData = $result->fetch_assoc();
            $stmt->close();
            
            $nprod = $cargaData['Nprod'] ?? null;
            
            $success = cancelLoad($link, 0, $username, $currentTime, $cargasid);
            $success = $success && removeMalotesFromLoad($link, $cargasid);
            
            if ($nprod) {
                $success = $success && cancelNprod($link, 0, $username, $currentTime, $nprod);
            }
            
            if ($success) {
                echo '<script>window.location.href = "mainmenu.php";</script>';
                exit;
            }
        }
    }
    
    // Retornar para produção (apenas para estado 3)
    if (isset($_POST['savereturntoprod'])) {
        $cargasid = filter_input(INPUT_POST, 'cargasid', FILTER_VALIDATE_INT);
        
        if ($cargasid && returnToProduction($link, $cargasid, $username, $currentTime)) {
            echo '<script>window.location.href = "mainmenu.php";</script>';
            exit;
        }
    }
}

function fetchMalotesCargas($link, $cargaid) {
    $sql = "SELECT medida_part, COUNT(*) AS qtd, COUNT(DISTINCT Part_qual) AS qualidades
            FROM tblmalotes 
            WHERE Carga = ? 
            GROUP BY medida_part
            ORDER BY Part_length, Part_width, Part_thick";
    
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $cargaid);
    $stmt->execute();
    $result = $stmt->get_result();
    $malotes = [];
    while ($row = $result->fetch_assoc()) {
        $malotes[] = $row;
    }
    $stmt->close();
    return $malotes;
}

function fetchCargas($link) {
    $sql = "SELECT c.*, cli.Nome AS ClienteNome, cli.Abreviado AS ClienteAbreviado
            FROM tblcargas c
            LEFT JOIN tblclientes cli ON c.Cliente = cli.ClienteID
            WHERE c.Estado BETWEEN 3 AND 7 
            ORDER BY c.Estado DESC, c.carga ASC";
    
    $stmt = $link->prepare($sql);
    $stmt->execute();
    
    return $stmt->get_result();
}

// Função para determinar quais botões mostrar baseado no estado
function getButtonsForState($estado, $cargasid) {
    $buttons = '';
    
    switch($estado) {
        case 3:
            // Botão voltar produção, botão próximo, botão cancelar
            $buttons .= '
                <button type="button" class="btn btn-sm btn-outline-warning" 
                        data-bs-toggle="modal" data-bs-target="#returntoprod" 
                        data-cargasid="' . htmlspecialchars($cargasid) . '" 
                        title="Voltar para Produção">
                    <i class="bi bi-arrow-return-left"></i>
                </button>
                <form method="POST" action="" style="display: inline-block;">
                    <input type="hidden" name="cargasid" value="' . htmlspecialchars($cargasid) . '">
                    <input type="hidden" name="new_state" value="4">
                    <button type="submit" name="next_state" class="btn btn-sm btn-outline-primary" 
                            title="Avançar Aquecimento">
                        <i class="bi bi-arrow-up"></i>
                    </button>
                </form>
                <button type="button" class="btn btn-sm btn-outline-danger" 
                        data-bs-toggle="modal" data-bs-target="#cancelcarga" 
                        data-cargasid="' . htmlspecialchars($cargasid) . '" 
                        title="Cancelar Carga">
                    <i class="bi bi-x-octagon"></i>
                </button>';
            break;
            
        case 4:
            // Botão anterior, botão próximo, botão cancelar
            $buttons .= '
                <form method="POST" action="" style="display: inline-block;">
                    <input type="hidden" name="cargasid" value="' . htmlspecialchars($cargasid) . '">
                    <input type="hidden" name="new_state" value="3">
                    <button type="submit" name="prev_state" class="btn btn-sm btn-outline-secondary" 
                            title="Voltar Produzida">
                        <i class="bi bi-arrow-down"></i>
                    </button>
                </form>
                <form method="POST" action="" style="display: inline-block;">
                    <input type="hidden" name="cargasid" value="' . htmlspecialchars($cargasid) . '">
                    <input type="hidden" name="new_state" value="5">
                    <button type="submit" name="next_state" class="btn btn-sm btn-outline-primary" 
                            title="Avançar Arrefecimento">
                        <i class="bi bi-arrow-up"></i>
                    </button>
                </form>
                <button type="button" class="btn btn-sm btn-outline-danger" 
                        data-bs-toggle="modal" data-bs-target="#cancelcarga" 
                        data-cargasid="' . htmlspecialchars($cargasid) . '" 
                        title="Cancelar Carga">
                    <i class="bi bi-x-octagon"></i>
                </button>';
            break;
            
        case 5:
            // Botão anterior, botão próximo, botão cancelar
            $buttons .= '
                <form method="POST" action="" style="display: inline-block;">
                    <input type="hidden" name="cargasid" value="' . htmlspecialchars($cargasid) . '">
                    <input type="hidden" name="new_state" value="4">
                    <button type="submit" name="prev_state" class="btn btn-sm btn-outline-secondary" 
                            title="Voltar Aquecimento">
                        <i class="bi bi-arrow-down"></i>
                    </button>
                </form>
                <form method="POST" action="" style="display: inline-block;">
                    <input type="hidden" name="cargasid" value="' . htmlspecialchars($cargasid) . '">
                    <input type="hidden" name="new_state" value="6">
                    <button type="submit" name="next_state" class="btn btn-sm btn-outline-primary" 
                            title="Avançar Tratamento FKR">
                        <i class="bi bi-arrow-up"></i>
                    </button>
                </form>
                <button type="button" class="btn btn-sm btn-outline-danger" 
                        data-bs-toggle="modal" data-bs-target="#cancelcarga" 
                        data-cargasid="' . htmlspecialchars($cargasid) . '" 
                        title="Cancelar Carga">
                    <i class="bi bi-x-octagon"></i>
                </button>';
            break;
            
        case 6:
            // Botão anterior, botão próximo, botão cancelar
            $buttons .= '
                <form method="POST" action="" style="display: inline-block;">
                    <input type="hidden" name="cargasid" value="' . htmlspecialchars($cargasid) . '">
                    <input type="hidden" name="new_state" value="5">
                    <button type="submit" name="prev_state" class="btn btn-sm btn-outline-secondary" 
                            title="Voltar Arrefecimento">
                        <i class="bi bi-arrow-down"></i>
                    </button>
                </form>
                <form method="POST" action="" style="display: inline-block;">
                    <input type="hidden" name="cargasid" value="' . htmlspecialchars($cargasid) . '">
                    <input type="hidden" name="new_state" value="7">
                    <button type="submit" name="next_state" class="btn btn-sm btn-outline-primary" 
                            title="Avançar Pronta a Carregar">
                        <i class="bi bi-arrow-up"></i>
                    </button>
                </form>
                <button type="button" class="btn btn-sm btn-outline-danger" 
                        data-bs-toggle="modal" data-bs-target="#cancelcarga" 
                        data-cargasid="' . htmlspecialchars($cargasid) . '" 
                        title="Cancelar Carga">
                    <i class="bi bi-x-octagon"></i>
                </button>';
            break;
            
        case 7:
            // Botão anterior, botão despachar, botão cancelar
            $buttons .= '
                <form method="POST" action="" style="display: inline-block;">
                    <input type="hidden" name="cargasid" value="' . htmlspecialchars($cargasid) . '">
                    <input type="hidden" name="new_state" value="6">
                    <button type="submit" name="prev_state" class="btn btn-sm btn-outline-secondary" 
                            title="Voltar para Tratamento FKR">
                        <i class="bi bi-arrow-down"></i>
                    </button>
                </form>
                <button type="button" class="btn btn-sm btn-outline-success" 
                        data-bs-toggle="modal" data-bs-target="#loadeddate" 
                        data-cargasid="' . htmlspecialchars($cargasid) . '" 
                        title="Despachar Carga">
                    <i class="bi bi-truck"></i>
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger" 
                        data-bs-toggle="modal" data-bs-target="#cancelcarga" 
                        data-cargasid="' . htmlspecialchars($cargasid) . '" 
                        title="Cancelar Carga">
                    <i class="bi bi-x-octagon"></i>
                </button>';
            break;
    }
    
    return $buttons;
}
?>
<!DOCTYPE html>
<html lang="pt">
<body>
<div class="container">
    <div class="row">
        <div class="col">
            <ul class="list-unstyled" id="carga_list">
                <?php
                $cargas = fetchCargas($link);
                if ($cargas && $cargas->num_rows > 0): 
                    while ($row = $cargas->fetch_assoc()): 
                        $malotes = fetchMalotesCargas($link, $row['CargasID']);
                        $estadoClass = 'estado-' . $row['Estado'];
                        $clientName = !empty($row['ClienteAbreviado']) ? $row['ClienteAbreviado'] : $row['ClienteNome'];
                ?>
                    <li data-post-id="<?= htmlspecialchars($row['CargasID']) ?>" title="<?= htmlspecialchars($row['motorista']) ?>">
                        <div class="post-outer <?= $estadoClass ?>">
                            <div class="row align-items-center">
                                <div class="col">
                                    <h5 class="post-title mb-0">
                                        <a href="editarcarga.php?carga=<?= htmlspecialchars($row['CargasID']) ?>">
                                            <?= htmlspecialchars($row['Carga']) ?>
                                        </a>
                                        <small class="text-muted"><?= htmlspecialchars($clientName) ?></small>
                                        <?php 
                                        if (isset($row['Certificado']) && $row['Certificado'] > 0 && $row['Certificado'] != 1) {
                                            echo getCertificacaoHtml($row['Certificado'], 'badge');
                                        }
                                        ?>
                                    </h5>
                                </div>
                                <div class="col post-desc">
                                    <?php
                                    $medidas = array_column($malotes, 'medida_part');
                                    $total = count($medidas);
                                    $displayed = array_slice($medidas, 0, 5);
                                    
                                    foreach ($displayed as $medida) {
                                        echo " · " . htmlspecialchars($medida);
                                    }
                                    
                                    if ($total > 5) {
                                        echo " <span class='text-muted'>mais " . ($total - 5) . "</span>";
                                    } elseif ($total === 0) {
                                        echo "<span class='text-muted'>Sem malotes</span>";
                                    }
                                    ?>
                                </div>
                                <div class="col-md-2 button-container">
                                    <?= getButtonsForState($row['Estado'], $row['CargasID']) ?>
                                </div>
                            </div>
                        </div>
                    </li>
                <?php 
                    endwhile; 
                else: 
                ?>
                    <div class="alert alert-info" role="alert">
                        <i class="bi bi-info-circle"></i>
                        <strong>Informação:</strong> Não existem cargas preparadas no momento.
                    </div>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</div>

<!-- Return to Production Modal -->
<div class="modal fade" id="returntoprod" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="cargasid" id="modal_returntoprod">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title">Confirmar Retorno à Produção</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Tem certeza que deseja <strong>retornar esta carga para produção</strong>?</p>
                    <div class="alert alert-warning">
                        <strong>Atenção:</strong> Esta ação irá:
                        <ul>
                            <li>Alterar o estado da Carga para "Em produção"</li>
                            <li>Alterar o estado da Nota de Produção para "Em produção"</li>
                            <li>Reverter a última medida completa para incompleta</li>
                        </ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Voltar</button>
                    <button type="submit" name="savereturntoprod" class="btn btn-warning">Confirmar Retorno</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Loaded Date Modal -->
<div class="modal fade" id="loadeddate" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="cargasid" id="modal_cargasid">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Despachar Carga</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="loadedDate" class="form-label">Data de Despacho</label>
                        <input type="date" name="loaded" id="loadedDate" class="form-control" required>
                        <div class="form-text">Selecione a data em que a carga será despachada.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" name="saveload" class="btn btn-success">Confirmar Despacho</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Cancel Carga Modal -->
<div class="modal fade" id="cancelcarga" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="cargasid" id="modal_cancel_cargasid">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">Confirmar Cancelamento</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p><strong>Tem certeza que deseja CANCELAR esta carga?</strong></p>
                    <div class="alert alert-danger">
                        <strong>⚠️ Atenção:</strong> Esta ação é irreversível e irá:
                        <ul>
                            <li>Remover todos os malotes associados a esta carga</li>
                            <li>Cancelar a Nota de Produção associada</li>
                            <li>Limpar os dados da carga</li>
                        </ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Voltar</button>
                    <button type="submit" name="savecancelcarga" class="btn btn-danger">Confirmar Cancelamento</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
$(document).ready(function(){
    // Loaded Date Modal
    $('#loadeddate').on('show.bs.modal', function(event) {
        var button = $(event.relatedTarget);
        var cargasid = button.data('cargasid');
        $('#modal_cargasid').val(cargasid);
        $('input[name="loaded"]').val(new Date().toISOString().split('T')[0]);
    });

    // Cancel Carga Modal
    $('#cancelcarga').on('show.bs.modal', function(event) {
        var button = $(event.relatedTarget);
        var cargasid = button.data('cargasid');
        $('#modal_cancel_cargasid').val(cargasid);
    });

    // Return to Prod Modal
    $('#returntoprod').on('show.bs.modal', function(event) {
        var button = $(event.relatedTarget);
        var cargasid = button.data('cargasid');
        $('#modal_returntoprod').val(cargasid);
    });
});
</script>

<style>
/*.estado-4 { border-left: 10px solid #eeb108; }
.estado-5 { border-left: 10px solid #85d4e7; }
.estado-6 { border-left: 10px solid #daf109; }
.estado-7 { border-left: 10px solid #3deb12; }*/
.btn-sm { margin: 0 2px; }
form { display: inline-block; }
</style>
</body>
</html>