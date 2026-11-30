<?php
require_once "config.php";

if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header("location: index.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle Cancel Production Note Request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['savecancelnprod'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("CSRF validation failed!");
    }

    $nprodid = filter_input(INPUT_POST, 'nprodid', FILTER_VALIDATE_INT);
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');

    if ($nprodid) {
        $stmt = $link->prepare("UPDATE tblnprod SET Estado = ?, NumNprod = ?, Edited_by = ?, Edited_at = ? WHERE NprodID = ?");
        if ($stmt) {
            $estado = 0;
            $numnprod = null;
            $stmt->bind_param("isssi", $estado, $numnprod, $username, $currentTime, $nprodid);
            $stmt->execute();
            $stmt->close();
        } else {
            error_log("Error preparing statement: " . $link->error);
            die("An error occurred while confirming estado.");
        }
    } else {
        die("Invalid input data.");
    }
}

// Handle Criar Carga Request via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['savecriarcarga'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("CSRF validation failed!");
    }
    // Validar o NprodID
    $nprodid = filter_input(INPUT_POST, 'nprodid', FILTER_VALIDATE_INT);
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');

    if ($nprodid) {
        // Atualizar o estado da Nota de Produção para 3
        $stmt_nprod = $link->prepare("UPDATE tblnprod SET Estado = ?, Edited_by = ?, Edited_at = ? WHERE NprodID = ?");
        if ($stmt_nprod) {
            $estado_nprod = 3;
            $stmt_nprod->bind_param("issi", $estado_nprod, $username, $currentTime, $nprodid);
            $stmt_nprod->execute();
            $stmt_nprod->close();
        }

        // Procurar a carga correspondente na tabela tblcargas
        $stmt_getcrg = $link->prepare("SELECT CargasID FROM tblcargas WHERE Nprod = ? AND Estado = 50 LIMIT 1");
        if ($stmt_getcrg) {
            $stmt_getcrg->bind_param("i", $nprodid);
            $stmt_getcrg->execute();
            $stmt_getcrg->bind_result($cargaid);
            $stmt_getcrg->fetch();
            $stmt_getcrg->close();
        }

                // Se encontrou a carga, alterar seu estado para 1
        $stmt_crg = $link->prepare("UPDATE tblcargas SET Estado = ?, Edited_by = ?, Edited_at = ? WHERE CargasID = ?");
        if ($stmt_crg) {
            $estado_crg = 1;
            $stmt_crg->bind_param("issi", $estado_crg, $username, $currentTime, $cargaid);
            $stmt_crg->execute();
            $stmt_crg->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt">
  <head>

  </head>
  <body>
    <div class="container">
        <div class="row">
            <ul class="list-unstyled" id="emprod_list">
            <?php
                //get rows query
                $query = mysqli_query($link, "SELECT * FROM tblnprod WHERE Estado = '2' ORDER BY Ordem ASC");
                //number of rows
                $rowCount = mysqli_num_rows($query);
                if($rowCount > 0){
                    while($row = mysqli_fetch_assoc($query)){
                        $client = $row['Cliente'];
                        $stmt_cliente = $link->prepare("SELECT * FROM tblclientes WHERE ClienteID = ?");
                        $stmt_cliente->bind_param("i", $client);
                        $stmt_cliente->execute();
                        $query_cliente = $stmt_cliente->get_result();
                        $cli = $query_cliente->fetch_assoc();
                        $stmt_cliente->close();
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
                                        </h5>
                                    </div>
                                    <div class="col post-desc">
                                        <?php 
                                            $mal_query = mysqli_query($link, "SELECT * FROM tblmalotesnprod WHERE Nprod = '$nprodid' AND Estado = 1 GROUP BY Mal_Partsize ORDER BY MaloteID ASC");
                                            $mal_rowCount = mysqli_num_rows($mal_query);
                                            if($mal_rowCount > 0){
                                                while($mal = mysqli_fetch_assoc($mal_query)){
                                                    $part_size = $mal['Mal_Partsize'];
                                                    echo " - {$part_size}";
                                                }
                                            } 
                                        ?>
                                    </div>
                                    <div class="col-md-2 button-container">
										<button type="button" class="bi bi-truck-flatbed btn-sm" data-bs-toggle="modal" data-bs-target="#criarcarga" data-nprodid="<?php echo $nprodid; ?>"></button>
                                        <button id="btn_cancel" type="button" class="bi bi-x-octagon btn-sm" data-bs-toggle="modal" data-bs-target="#cancelnprod" data-nprodid="<?php echo $row['NprodID']; ?>"></button>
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

    <div class="modal fade" id="cancelnprod" tabindex="-1" aria-labelledby="cancelnprodLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="nprodid" id="modal_cancel_nprodid">
                    <div class="modal-header">
                        <h5 class="modal-title" id="cancelnprodLabel">Confirmar Estado</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>Tem certeza de que deseja cancelar a nota de produção?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" name="savecancelnprod" class="btn btn-primary">Confirmar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="criarcarga" tabindex="-1" aria-labelledby="CriarCargaLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="nprodid" id="modal_criar_carga">
                    <div class="modal-header">
                        <h5 class="modal-title" id="CriarCargaLabel">Confirmar Estado</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>Tem a certeza que quer transformar esta Nota de Produção em Carga?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" name="savecriarcarga" class="btn btn-primary">Confirmar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function(){
            // Abrir o modal de criação de carga
            $('#criarcarga').on('show.bs.modal', function(event) {
                let nprodid = $(event.relatedTarget).data('nprodid');
                $('#modal_criar_carga').val(nprodid); // Definir o valor do campo oculto
            });

 			// Cancel Modal
        	$('#cancelnprod').on('show.bs.modal', function (event) {
            	let nprodid = $(event.relatedTarget).data('nprodid');
            	$('#modal_cancel_nprodid').val(nprodid);
        	});
		});
    </script>
  </body>
</html>
