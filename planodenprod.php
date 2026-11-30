<?php
require_once "config.php";
require_once "functions.php";
checkAuth();

function getNextCrgOrdem($link) {
    $sql = "SELECT MAX(Ordem) AS MaxOrdem FROM tblcargas;";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_array($result, MYSQLI_ASSOC);
    return ($row["MaxOrdem"] ?? 0) + 1;
}

// Processar POST antes de qualquer saída HTML
if (isset($_POST['savechangestatus'])) {
    $nprodid = filter_input(INPUT_POST, 'nprodid', FILTER_VALIDATE_INT);
    if ($nprodid > 0) {
        updateNprodState($link, $nprodid, 2);
        updateCargadState($link, $nprodid, 2);
        
        // Redirecionar usando JavaScript em vez de header
        echo '<script>window.location.href = "mainmenu.php";</script>';
        exit;
    }
}

if (isset($_POST['savecancelnprod'])) {
    $nprodid = filter_input(INPUT_POST, 'nprodid', FILTER_VALIDATE_INT);
    
    if ($nprodid > 0) {
        updateNprodState($link, $nprodid, 0);
        updateCargadState($link, $nprodid, 0);
        
        // Redirecionar usando JavaScript em vez de header
        echo '<script>window.location.href = "mainmenu.php";</script>';
        exit;
    }
}

?>
<div class="container">
    <div class="row">
        <ul class="list-unstyled" id="nprod_list">
        <?php
            $query = mysqli_query($link, "SELECT *, Certificado FROM tblnprod WHERE Estado = 1 AND planeada = 1 ORDER BY Ordem ASC, Nprod ASC");
            $rowCount = mysqli_num_rows($query);
            if($rowCount > 0){
                while($row = mysqli_fetch_assoc($query)){
                    $idcliente = $row['Cliente'];
                    $query_cliente = mysqli_query($link, "SELECT * FROM tblclientes WHERE ClienteID = '$idcliente'");
                    $cli = mysqli_fetch_assoc($query_cliente);
                    $nprodid = $row['NprodID'];
                    $linhaClass = 'linha-' . $row['Linha'];
                    ?>
                    <li data-post-id="<?php echo $row["NprodID"]; ?>">
                        <div class="post-outer <?php echo $linhaClass; ?>">
                            <div class="row">
                                <div class="col">
                                    <h5 class="post-title">
                                        <?php echo ucfirst($row["Nprod"])?>
                                        <a href="editarnprod.php?nprod=<?=$nprodid?>">
                                            <?php echo htmlspecialchars(!empty($cli["Abreviado"]) ? $cli["Abreviado"] : ucfirst($cli["Nome"]), ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                        <?php echo getCertificacaoHtml($row['Certificado'], 'badge'); ?>
                                    </h5>
                                </div>
                                <div class="col post-desc">
                                    <?php 
                                        $mal_query = mysqli_query($link, "SELECT medida_part, segunda, COUNT(*) as total 
                                                    FROM tblmalotesnprod 
                                                    WHERE Nprod = '$nprodid' AND Estado = 1 
                                                    GROUP BY medida_part, segunda
                                                    ORDER BY Part_length, Part_width, Part_thick ASC");
                                        
                                        $mal_rowCount = mysqli_num_rows($mal_query);
                                        $measures = [];
                                        
                                        if($mal_rowCount > 0){
                                            while($mal = mysqli_fetch_assoc($mal_query)){
                                                $part_size = $mal['medida_part'];
                                                $total = $mal['total'];
                                                $segunda = $mal['segunda'];
                                                
                                                if ($segunda == 1) {
                                                    $measures[] = $part_size . ' 1ª/2ª';
                                                } else {
                                                    $measures[] = $part_size . ' 1ª';
                                                }
                                            }
                                            echo implode(' - ', $measures);
                                        } 
                                    ?>
                                </div>
                                <div class="col-md-2 button-container">
                                    <button type="button" class="btn btn-outline-success btn-sm" 
                                            data-bs-toggle="modal" data-bs-target="#changeStatusModal" 
                                            data-nprodid="<?php echo $nprodid; ?>" 
                                            data-idcliente="<?php echo $idcliente; ?>" 
                                            title="Colocar em Produção">
                                        <i class="bi bi-gear"></i>
                                    </button>

                                    <button type="button" class="btn btn-outline-danger btn-sm" 
                                            data-bs-toggle="modal" data-bs-target="#cancelnprod" 
                                            data-nprodid="<?php echo $row['NprodID']; ?>" 
                                            title="Cancelar Carga">
                                        <i class="bi bi-x-octagon"></i>
                                    </button>

                                </div>
                            </div>
                        </div>
                    </li>
                <?php }
            } else { ?>
                <div class="alert icon-alert with-arrow alert-danger form-alter" role="alert">
                    <i class="fa fa-fw fa-times-circle"></i>
                    <strong> Nota !</strong> <span class="warning-message"> A Lista está vazia. </span>
                </div>
            <?php }?>
        </ul>
    </div>
</div>

<!-- MODAIS -->
<div class="modal fade" id="cancelnprod" tabindex="-1" aria-labelledby="cancelnprodLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="nprodid" id="modal_cancel_nprodid">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="cancelnprodLabel">Confirmar Cancelamento</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p><strong>Tem certeza de que deseja cancelar a nota de produção?</strong></p>
                    <div class="alert alert-danger">
                        <strong>⚠️ Atenção:</strong> Esta ação é irreversível e irá cancelar a nota de produção e as cargas associadas.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" name="savecancelnprod" class="btn btn-danger">Confirmar Cancelamento</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="changeStatusModal" tabindex="-1" aria-labelledby="changeStatusModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="nprodid" id="modal_change_nprodid">
                <input type="hidden" name="idcliente" id="modal_change_idcliente">
                <input type="hidden" name="novo_estado" value="2">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="changeStatusModalLabel">Alterar Estado</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Tem certeza de que deseja colocar em produção?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" name="savechangestatus" class="btn btn-primary">Confirmar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Inicializar sortable para as notas de produção
    $("#nprod_list").sortable({
        placeholder: "ui-state-placeholder",
        update: function(event, ui) {
            var post_order_ids = new Array();
            $('#nprod_list li').each(function() {
                post_order_ids.push($(this).data("post-id"));
            });
            $.ajax({
                url: "update_nprod.php",
                method: "POST",
                data: {post_order_ids: post_order_ids},
                success: function(data) {
                    if(data == "success") {
                        // Mostrar mensagem de sucesso
                        $(".alert-success").show().delay(2000).fadeOut();
                    } else {
                        // Mostrar mensagem de erro
                        $(".alert-danger").show().delay(2000).fadeOut();
                    }
                },
                error: function() {
                    $(".alert-danger").show().delay(2000).fadeOut();
                }
            });
        }
    });

    // Configurar o modal de cancelamento
    $('#cancelnprod').on('show.bs.modal', function(event) {
        var button = $(event.relatedTarget);
        var nprodid = button.data('nprodid');
        $('#modal_cancel_nprodid').val(nprodid);
        console.log('NprodID para cancelar:', nprodid);
    });

    // Configurar o modal de mudança de status
    $('#changeStatusModal').on('show.bs.modal', function(event) {
        var button = $(event.relatedTarget);
        var nprodid = button.data('nprodid');
        var idcliente = button.data('idcliente');
        $('#modal_change_nprodid').val(nprodid);
        $('#modal_change_idcliente').val(idcliente);
        console.log('NprodID para produção:', nprodid);
    });
});
</script>

<style>
    #nprod_list li.ui-sortable-helper {
        opacity: 0.7;
        background-color: var(--superficie-2);
    }
    #nprod_list li.ui-sortable-placeholder {
        border: 2px dashed #007bff;
        background-color: var(--superficie-2);
        visibility: visible !important;
        height: auto;
        margin-bottom: 10px;
        border-radius: 5px;
    }
    .post-outer {
        cursor: grab;
    }
    .post-outer:active {
        cursor: grabbing;
    }
</style>