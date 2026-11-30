<?php
require_once "config.php";
checkAuth();

function fetchCargas($link) {
    $stmt = $link->prepare("SELECT * FROM tblcargas WHERE Estado = 6 ORDER BY Carga ASC;");
    $stmt->execute();
    return $stmt->get_result();
}

function fetchClient($link, $clientId) {
    $stmt = $link->prepare("SELECT * FROM tblclientes WHERE ClienteID = ?");
    $stmt->bind_param("i", $clientId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function fetchMalotes($link, $cargasid) {
    $stmt = $link->prepare("SELECT DISTINCT Mal_Partsize FROM tblmalotes WHERE Carga = ? ORDER BY MaloteID ASC");
    $stmt->bind_param("i", $cargasid);
    $stmt->execute();
    return $stmt->get_result();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (isset($_POST['saveestado'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token'])) {
        die("CSRF validation failed!");
    }

    $cargasid = filter_input(INPUT_POST, 'cargasid', FILTER_VALIDATE_INT);
    $username = isset($_SESSION['username']) ? $_SESSION['username'] : 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');

    if ($cargasid) {
        $estado = 7;

        // Atualiza o estado da carga
        $stmt = $link->prepare("UPDATE tblcargas SET Estado = ?, Edited_by = ?, Edited_at = ? WHERE CargasID = ?");
        if ($stmt) {
            $stmt->bind_param("sssi", $estado, $username, $currentTime, $cargasid);
            $stmt->execute();
            $stmt->close();
        } else {
            error_log("Error preparing statement for tblcargas: " . $link->error);
            die("An error occurred while saving the load data.");
        }

        // Atualiza o estado dos malotes dessa carga
        $stmt_malotes = $link->prepare("UPDATE tblmalotes SET Estado = ? WHERE Carga = ?");
        if ($stmt_malotes) {
            $stmt_malotes->bind_param("ii", $estado, $cargasid);
            $stmt_malotes->execute();
            $stmt_malotes->close();
        } else {
            error_log("Error preparing statement for tblmalotes: " . $link->error);
            die("An error occurred while updating the malotes.");
        }

        $stmt_cod = $link->prepare("SELECT Carga FROM tblcargas WHERE CargasID = ?");
        $stmt_cod->bind_param("i", $cargasid);
        $stmt_cod->execute();
        $stmt_cod->bind_result($codigoCarga);
        $stmt_cod->fetch();
        $stmt_cod->close();
        $_SESSION['mensagem'] = "Carga {$codigoCarga} marcada como pronta a carregar.";
        header("Location: tablettratquim.php");
        exit;
    } else {
        die("Invalid input data.");
    }
}
?>

<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <?php include 'tabletheader.php'; ?>
    <title>Tratamento Químico</title>
</head>
<body>
    <?php include 'tabletmenu.php'; ?>

    <h1 class="titulo-pagina">
        Tratamento Químico
        <small>Toque numa carga para confirmar que está pronta a carregar</small>
    </h1>

    <?php if (isset($_SESSION['mensagem'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($_SESSION['mensagem']); unset($_SESSION['mensagem']); ?></div>
    <?php endif; ?>

    <div class="lista-cargas">
        <?php
        $cargas = fetchCargas($link);
        if ($cargas->num_rows > 0) {
            while ($row = $cargas->fetch_assoc()) {
                $client = fetchClient($link, $row['Cliente']);
                $malotes = fetchMalotes($link, $row['CargasID']);
                $medidas = [];
                while ($malote = $malotes->fetch_assoc()) {
                    $medidas[] = $malote['Mal_Partsize'];
                }
                ?>
                <button type="button" class="btn-carga" data-bs-toggle="modal" data-bs-target="#loadready"
                        data-cargasid="<?php echo (int) $row['CargasID']; ?>"
                        data-carga="<?php echo htmlspecialchars($row['Carga']); ?>">
                    <strong><?php echo htmlspecialchars($row['Carga']); ?></strong> -
                    <?php echo htmlspecialchars(!empty($client["Abreviado"]) ? $client["Abreviado"] : ucfirst($client["Nome"]), ENT_QUOTES, 'UTF-8'); ?>
                    <span class="btn-carga-medidas"><?php echo htmlspecialchars(implode(' - ', $medidas)); ?></span>
                </button>
                <?php
            }
        } else {
            ?>
            <div class="alert alert-info" role="alert" style="grid-column: 1 / -1;">
                <i class="bi bi-info-circle"></i> Não há cargas a aguardar tratamento químico.
            </div>
            <?php
        }
        ?>
    </div>

    <div class="modal fade" id="loadready" tabindex="-1" aria-labelledby="loadcargaLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="cargasid" id="modal_cargasid">
                    <div class="modal-header">
                        <h5 class="modal-title" id="loadcargaLabel">Confirmar Estado</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="fs-4 mb-0">A carga <strong id="modal_carga_nome"></strong> está pronta a carregar?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-lg" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" name="saveestado" class="btn btn-primary btn-lg">Confirmar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script>
    $(document).ready(function(){
        $('#loadready').on('show.bs.modal', function (event) {
            var button = $(event.relatedTarget);
            var cargasid = button.data('cargasid');
            $('#modal_cargasid').val(cargasid);
            $('#modal_carga_nome').text(button.data('carga'));
        });
    });
    </script>
</body>
</html>
