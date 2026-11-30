<?php
// Initialize the session
require_once "config.php";
checkAuth();

// Ativar exibição de erros para debug
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ============================================
// DEFINIR O CARGAID LOGO NO INÍCIO
// ============================================
if (isset($_GET['carga'])) {
    $cargaid = (int)$_GET['carga'];
    $cargaid_original = $cargaid;
    
    error_log("=== EDITAR CARGA ===");
    error_log("Carga ID original: " . $cargaid);
} else {
    echo 'Não especificou a Carga.';
    header("refresh:2;url=index.php");
    exit;
}

// ============================================
// VERIFICAR ESTADO DA CARGA
// ============================================
$sql_estado = "SELECT Estado FROM tblcargas WHERE CargasID = ?";
$stmt_estado = $link->prepare($sql_estado);
$stmt_estado->bind_param("i", $cargaid);
$stmt_estado->execute();
$result_estado = $stmt_estado->get_result();
$row_estado = $result_estado->fetch_assoc();
$estado_atual_carga = $row_estado['Estado'] ?? 0;
$stmt_estado->close();

$pode_editar_malotes = ($estado_atual_carga <= 7);

if (isset($_POST['toggle_completa'])) {
    header('Content-Type: application/json');
    
    $malote_id = intval($_POST['malote_id']);
    $completa = intval($_POST['completa']);
    
    $username = isset($_SESSION["username"]) ? $_SESSION["username"] : 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
    
    $sql_update = "UPDATE tblmalotesnprod SET completa = ?, edited_by = ?, edited_at = ? WHERE MaloteID = ?";
    $stmt_update = $link->prepare($sql_update);
    
    if (!$stmt_update) {
        echo json_encode(['success' => false, 'error' => 'Erro na preparação: ' . $link->error]);
        exit;
    }
    
    $stmt_update->bind_param("issi", $completa, $username, $currentTime, $malote_id);
    
    if ($stmt_update->execute()) {
        echo json_encode(['success' => true, 'completa' => $completa]);
    } else {
        echo json_encode(['success' => false, 'error' => $stmt_update->error]);
    }
    $stmt_update->close();
    exit;
}

$pedido = $carga = $obs = "";
$estado_before = $estado_after = "";

function fetchCargaData($link, $cargaid) {
    $sql_command = "SELECT * FROM tblcargas WHERE CargasID = ?";
    $stmt = $link->prepare($sql_command);
    $stmt->bind_param('i', $cargaid);
    $stmt->execute();
    $result = $stmt->get_result();
    $row_carga = $result->fetch_assoc();
    $stmt->close();
    return $row_carga;
}

function fetchClientData($link, $clienteid) {
    $sql = "SELECT Nome FROM tblclientes WHERE ClienteID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param('i', $clienteid);
    $stmt->execute();
    $stmt->bind_result($cliente);
    $stmt->fetch();
    $stmt->close();
    return $cliente;
}

function fetchDescargaData($link, $descargaid) {
    $sql = "SELECT local FROM tbldescargas WHERE DescargasID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param('i', $descargaid);
    $stmt->execute();
    $stmt->bind_result($descarga);
    $stmt->fetch();
    $stmt->close();
    return $descarga;
}

function updateNprod($link, $certificate, $ht, $nprodid){
    $sql = "UPDATE tblnprod SET Certificado = ?, HT = ? WHERE nprodID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("iii", $certificate, $ht, $nprodid);
    $stmt->execute();
    $stmt->close();
}

$row = fetchCargaData($link, $cargaid);
$carga = $row["Carga"] ?? '';
$clienteid = $row["Cliente"] ?? 0;
$estado_before = $row["Estado"] ?? 1;
$obs = $row["Obs"] ?? '';
$pedido = $row["Pedido"] ?? '';
$data = $row["Data"] ?? date('Y-m-d');
$peso = $row["peso"] ?? 0;
$transporte = $row["transportador"] ?? 0;
$motorista = $row["motorista"] ?? '';
$descargaid = $row["descarga"] ?? 0;
$certificate = $row["Certificado"] ?? 1;
$ht = $row["HT"] ?? 1;
$nprodid = $row["Nprod"] ?? 0;

$nprodid_isolated = $nprodid;
$_SESSION['nprodid_current'] = $nprodid_isolated;

$cliente = fetchClientData($link, $clienteid);
$descarga = fetchDescargaData($link, $descargaid);

function fetchEstados($link) {
    $estados = [];
    $query = "SELECT EstadoID, Estado FROM tblestado WHERE EstadoID != 0 ORDER BY EstadoID";
    
    if ($result = mysqli_query($link, $query)) {
        while ($row = mysqli_fetch_assoc($result)) {
            $estados[$row['EstadoID']] = $row['Estado'];
        }
        mysqli_free_result($result);
    }
    return $estados;
}

function update_nprod_state($link, $nprodid, $estado_nprod){
    $sql = "UPDATE tblnprod SET Estado = ? WHERE NprodID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("ii", $estado_nprod, $nprodid);
    $stmt->execute();
    $stmt->close();
}

if (isset($_POST['terminar'])) {
    // Verificar se a carga pode ser editada
    if ($estado_atual_carga > 7) {
        $_SESSION['mensagem_modal'] = "Esta carga está finalizada e não pode ser editada.";
        $_SESSION['tipo_mensagem'] = "danger";
        header("Location: " . $_SERVER['REQUEST_URI']);
        exit;
    }

    // Capturar todos os valores do POST
    $peso = !empty($_POST["peso"]) ? (float)$_POST["peso"] : 0;
    $transporte = isset($_POST["transportador"]) ? (int)$_POST["transportador"] : 0;
    $motorista = isset($_POST["motorista"]) ? trim($_POST["motorista"]) : '';
    $descarga = isset($_POST["descarga"]) ? (int)$_POST["descarga"] : 0;
    $certificate = isset($_POST["certificate"]) ? (int)$_POST["certificate"] : 1;
    $obs = isset($_POST["obs"]) ? trim($_POST["obs"]) : '';
    $pedido = isset($_POST["pedido"]) ? trim($_POST["pedido"]) : '';
    $ht = isset($_POST["ht"]) ? (int)$_POST["ht"] : 0;

    $username = $_SESSION["username"] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');

    // ATUALIZAR A CARGA
    $update_sql = "UPDATE tblcargas SET 
        edited_by = ?,
        edited_at = ?,
        peso = ?,
        transportador = ?,
        motorista = ?,
        descarga = ?,
        Certificado = ?,
        HT = ?,
        Obs = ?,
        pedido = ?
        WHERE CargasID = ?";
        
    $stmt = mysqli_prepare($link, $update_sql);
    if (!$stmt) {
        die("Erro ao preparar a query: " . mysqli_error($link));
    }
    
    mysqli_stmt_bind_param($stmt, 'ssiisiiissi', 
        $username, 
        $currentTime,
        $peso,
        $transporte,
        $motorista,
        $descarga,
        $certificate,
        $ht,
        $obs,
        $pedido,
        $cargaid);
        
    if (mysqli_stmt_execute($stmt)) {
        
        // Atualizar Nprod
        $update_nprod_sql = "UPDATE tblnprod SET Certificado = ?, HT = ? WHERE nprodID = ?";
        $stmt_nprod = mysqli_prepare($link, $update_nprod_sql);
        mysqli_stmt_bind_param($stmt_nprod, 'iii', $certificate, $ht, $nprodid);
        mysqli_stmt_execute($stmt_nprod);
        mysqli_stmt_close($stmt_nprod);
        
        mysqli_stmt_close($stmt);
        
        header("Location: mainmenu.php");
        exit;
    } else {
        $_SESSION['mensagem_modal'] = "Erro ao atualizar: " . mysqli_error($link);
        $_SESSION['tipo_mensagem'] = "danger";
        header("Location: " . $_SERVER['REQUEST_URI']);
        exit;
    }
}

function fetchMalotes($link, $cargaid) {
    $result = mysqli_query($link, "SELECT * FROM tblmalotes WHERE Carga = '$cargaid' AND Estado != 0 ORDER BY Passaporte, Part_length, Part_width, Part_thick, Part_qual, MaloteID ASC");
    return $result;
}

// Handle adding malotes
if (isset($_POST['add_selected_to_carga'])) {
    if ($estado_atual_carga > 7) {
        $_SESSION['mensagem_modal'] = "Não é possível adicionar malotes a uma carga com estado superior a 7.";
        $_SESSION['tipo_mensagem'] = "danger";
    } elseif (!empty($_POST['malotes_to_add'])) {
        $malotes_to_add = $_POST['malotes_to_add'];
        $count = 0;
        
        foreach ($malotes_to_add as $maloteid) {
            $maloteid = filter_var($maloteid, FILTER_VALIDATE_INT);
            if ($maloteid === false || $maloteid <= 0) {
                continue;
            }
            
            $update_malote_sql = "UPDATE tblmalotes SET Carga = ? WHERE MaloteID = ?";
            $stmt = mysqli_prepare($link, $update_malote_sql);
            mysqli_stmt_bind_param($stmt, 'ii', $cargaid_original, $maloteid);
            
            if (mysqli_stmt_execute($stmt)) {
                $count++;
                if ($ht == 0) {
                    $update_estado_sql = "UPDATE tblmalotes SET Estado = 7 WHERE MaloteID = ?";
                    $stmt_estado = mysqli_prepare($link, $update_estado_sql);
                    mysqli_stmt_bind_param($stmt_estado, 'i', $maloteid);
                    mysqli_stmt_execute($stmt_estado);
                }
            }
        }
        
        $_SESSION['mensagem_modal'] = "$count malote(s) adicionado(s) com sucesso!";
        $_SESSION['tipo_mensagem'] = "success";
        header("Location: " . $_SERVER['REQUEST_URI']);
        exit;
    }
}

// Handle removing malotes
if (isset($_POST['remove_selected_from_carga'])) {
    if ($estado_atual_carga > 7) {
        $_SESSION['mensagem_modal'] = "Não é possível remover malotes de uma carga com estado superior a 7.";
        $_SESSION['tipo_mensagem'] = "danger";
    } elseif (!empty($_POST['malotes_to_remove'])) {
        $malotes_to_remove = $_POST['malotes_to_remove'];
        $count = 0;
        
        foreach ($malotes_to_remove as $maloteid) {
            $maloteid = filter_var($maloteid, FILTER_VALIDATE_INT);
            if ($maloteid === false || $maloteid <= 0) {
                continue;
            }
            
            $check_passaporte_sql = "SELECT Passaporte FROM tblmalotes WHERE MaloteID = ?";
            $stmt_check = mysqli_prepare($link, $check_passaporte_sql);
            mysqli_stmt_bind_param($stmt_check, 'i', $maloteid);
            mysqli_stmt_execute($stmt_check);
            $result_check = mysqli_stmt_get_result($stmt_check);
            $row_check = mysqli_fetch_assoc($result_check);
            
            $update_malote_sql = "UPDATE tblmalotes SET Carga = NULL WHERE MaloteID = ?";
            $stmt = mysqli_prepare($link, $update_malote_sql);
            mysqli_stmt_bind_param($stmt, 'i', $maloteid);
            mysqli_stmt_execute($stmt);
        }
        
        $_SESSION['mensagem_modal'] = "$count malote(s) removido(s) com sucesso!";
        $_SESSION['tipo_mensagem'] = "success";
        header("Location: " . $_SERVER['REQUEST_URI']);
        exit;
    }
}

require_once "resumocarga.php";
$resumo = obter_resumo_carga($link, $cargaid);

$mensagem_modal = $_SESSION['mensagem_modal'] ?? '';
$tipo_mensagem = $_SESSION['tipo_mensagem'] ?? '';
unset($_SESSION['mensagem_modal']);
unset($_SESSION['tipo_mensagem']);
?>


<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <style>
        .group-details {
            margin-left: 5px;
            flex-grow: 1;
        }
        .group-header {
            display: flex;
            justify-content: space-between;
            padding: 10px;
            border-bottom: 1px solid var(--borda);
        }
        .malote-group {
            margin-bottom: 5px;
            background-color: var(--superficie-2);
            border: 1px solid var(--borda);
            border-radius: 8px;
            padding: 5px;
        }
        .cert-highlight {
            background-color: #d4edda;
            color: #155724;
        }
        .select-highlight {
            background-color: #d4edda;
            color: #155724;
            font-weight: bold;
        }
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
        h5 {
            font-size: 1.1rem;
            margin: 0.3rem 0;
        }
        
        @media (max-width: 768px) {
            .container {
                padding: 0.1rem;
            }
            .form-control, .btn {
                padding: 0.15rem 0.3rem;
                font-size: 0.8rem;
            }
        }
        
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

        .btn-disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        
        /* Estilos para o modal com 3 colunas */
        .modal-dialog {
            max-width: 95%;
            width: 95%;
        }
        .modal-body {
            max-height: 75vh;
            overflow-y: auto;
        }
        .modal-body .table {
            font-size: 0.8rem;
        }
        .modal-body .table th {
            position: sticky;
            top: 0;
            background: var(--superficie);
            z-index: 10;
        }
        .coluna-malotes {
            max-height: 60vh;
            overflow-y: auto;
        }
        .coluna-malotes .malote-group {
            margin-bottom: 8px;
        }
        .badge-qualidade-1 {
            background-color: #28a745;
            color: white;
        }
        .badge-qualidade-2 {
            background-color: #ffc107;
            color: #000;
        }
        .btn-add-malote {
            width: 100%;
        }
        .total-malotes {
            font-size: 0.9rem;
            padding: 5px 10px;
            background-color: var(--superficie-2);
            border-radius: 5px;
            margin-bottom: 10px;
        }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>
    <div class="container fs-6">
        <form method="post" id="formEditarCarga">
            <h2>Editar Carga</h2>
            <input type="hidden" id="hidden_cargaid" value="<?php echo $cargaid_original; ?>">
            
            <?php if ($estado_atual_carga > 7): 
                $estados_disponiveis = fetchEstados($link);
                $estado_nome = $estados_disponiveis[$estado_before] ?? 'Desconhecido';
                ?>
                <div class="alert alert-warning">
                    <i class="bi bi-exclamation-triangle"></i> 
                    <strong>Aviso:</strong> Esta carga está com estado <?= $estado_nome ?>. 
                    Não é possível adicionar ou remover malotes.
                </div>
            <?php endif; ?>
            
            <div class="row p-2">
                <div class="form-group col-2">
                    <label><b>Carga</b></label>
                    <?php echo $carga; ?>
                </div>
                <div class="form-group col-2">
                    <label><b>Cliente</b></label>
                    <a href="editarcliente.php?cliente=<?=$clienteid?>"><?php echo $cliente;?></a>
                </div>
                <div class="form-group col col-lg-4">
                    <label><b>Local de Descarga</b></label>
                    <select name="descarga" class="form-control">
                        <?php
                        $estado = 1;
                        $stmt = $link->prepare("SELECT * FROM tbldescargas WHERE Cliente = ? AND Estado = ?");
                        $stmt->bind_param("ii", $clienteid, $estado);
                        $stmt->execute();
                        $result_desc = $stmt->get_result();

                        if ($result_desc->num_rows > 0) {
                            while ($row_desc = $result_desc->fetch_assoc()) {
                                $selected = ($row_desc['DescargasID'] == $descargaid) ? 'selected' : '';
                                echo "<option value='" . htmlspecialchars($row_desc['DescargasID']) . "' $selected>" . 
                                    htmlspecialchars($row_desc['Local']) . "</option>";
                            }
                        } else {
                            echo "<option value='' disabled>Sem locais definidos</option>";
                        }
                        $stmt->close();
                        ?>
                    </select>
                </div>
                <div class="form-group col-2">
                    <label><b>Estado</b></label>
                    <?php
                    $estados_disponiveis = fetchEstados($link);
                    $estado_nome = $estados_disponiveis[$estado_before] ?? 'Desconhecido';
                    ?>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($estado_nome) ?>" readonly disabled>
                    <input type="hidden" name="estado_after" value="<?= $estado_before ?>">
                </div>
                <div class="form-group col-2">
                    <label><b>Peso</b></label>
                    <input type="text" name="peso" class="form-control" value="<?php echo $peso; ?>">
                </div>
            </div>
            <div class="row p-2">
                <div class="form-group col col-lg-4">
                    <label><b>Observações</b></label>
                    <input type="text" name="obs" class="form-control" value="<?php echo $obs; ?>">
                </div>
                <div class="col col-lg-2">
                    <label><b>Pedido</b></label>
                    <input type="text" name="pedido" class="form-control" value="<?php echo $pedido; ?>">
                </div>
                <div class="col col-lg-1">
                    <label><b>Certificação</b></label>
                    <select name="certificate" class="form-control" id="certificateSelect" onchange="changeCertColor(this)">
                        <?php
                        $estado = 1;
                        $stmt_cert = $link->prepare("SELECT * FROM tblcertificacao WHERE Estado = ?");
                        $stmt_cert->bind_param("i", $estado);
                        $stmt_cert->execute();
                        $result_cert = $stmt_cert->get_result();

                        if ($result_cert->num_rows > 0) {
                            while ($row_cert = $result_cert->fetch_assoc()) {
                                $selected = ($row_cert['CertID'] == $certificate) ? 'selected' : '';
                                echo "<option value='" . htmlspecialchars($row_cert['CertID']) . "' $selected>" . htmlspecialchars($row_cert['Tipo']) . "</option>";
                            }
                        } else {
                            echo "<option value='' disabled>Sem certificações definidas</option>";
                        }
                        $stmt_cert->close();
                        ?>
                    </select>
                </div>
                <div class="col col-lg-1">
                    <label><b>Tratamanto HT?</b></label>
                    <select name="ht" class="form-control">
                        <option value="0" <?php if ($ht == 0) echo "selected"; ?>>Não</option>
                        <option value="1" <?php if ($ht == 1) echo "selected"; ?>>Sim</option>
                    </select>
                </div>
                <div class="form-group col-2">
                    <label><b>Transportador</b></label>
                    <select name="transportador" class="form-control">
                        <?php
                            $transporte_query = "SELECT * FROM tbltransportadores";
                            $transporte_result = mysqli_query($link, $transporte_query);
                            while ($transporte_row = mysqli_fetch_assoc($transporte_result)) {
                                $selected = ($transporte_row['TransporteID'] == $transporte) ? 'selected' : '';
                                echo "<option value='" . $transporte_row['TransporteID'] . "' $selected>" . $transporte_row['Nome'] . "</option>";
                            }
                        ?>
                    </select>
                </div>
                <div class="form-group col-2">
                    <label><b>Motorista</b></label>
                    <input type="text" name="motorista" class="form-control" value="<?php echo $motorista; ?>">
                </div>
            </div>
            <div class="row p-2">
                <div class="form-group col-6">
                    <?php include "madeiracliente.php"; ?>
                </div>
                <div class="form-group col-6">
                    <?php include "editnprodcarga.php"; ?>
                </div>
            </div>
            <div class="row p-2">
                <div class="form-group col-12">
                    <?= $resumo ?>
                </div>
            </div>
            <div class="row p-2">
                <div class="form-group">
                    <!-- <button type="button" class="btn btn-secondary" onclick="imprimirRelatorio('a5')">Imprimir A5</button>
                    <button type="button" class="btn btn-secondary" onclick="imprimirRelatorio('a4')">Imprimir A4</button> -->
                    <button type="button" class="btn btn-secondary" onclick="imprimirRelatorio('auto')">Imprimir</button>
                    <button type="button" class="btn btn-secondary" onclick="imprimirRelatorioCompleto()">
                        <i class="bi bi-files"></i> Imprimir Documentos dos Lotes
                    </button>
                    <?php if ($estado_atual_carga <= 7): ?>
                        <button type="button" class="btn btn-info" onclick="abrirModalMalotes()">
                            <i class="bi bi-plus-slash-minus"></i> Adicionar/Remover Malotes
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-info btn-disabled" disabled>
                            <i class="bi bi-lock"></i> Malotes Bloqueados
                        </button>
                    <?php endif; ?>
                    <button type="submit" name="terminar" form="formEditarCarga" class="btn btn-success">
                        Salvar alterações
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- MODAL COM 3 COLUNAS -->
    <div class="modal fade" id="modalMalotes" tabindex="-1" aria-labelledby="modalMalotesLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalMalotesLabel">
                        <i class="bi bi-box-seam"></i> Gerenciar Malotes - Carga: <?= htmlspecialchars($carga) ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- Mensagens de feedback -->
                    <?php if ($mensagem_modal): ?>
                        <div class="alert alert-<?= $tipo_mensagem ?> alert-dismissible fade show" role="alert">
                            <?= htmlspecialchars($mensagem_modal) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>
                    
                    <div class="row">
                        <!-- COLUNA 1: Malotes de 1ª Qualidade -->
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-header bg-success text-white">
                                    <i class="bi bi-star-fill"></i> 1ª Qualidade
                                    <span class="badge bg-light text-dark float-end" id="totalQ1">0</span>
                                </div>
                                <div class="card-body coluna-malotes">
                                    <form method="POST" action="" id="formAddMalotesQ1">
                                        <?php
                                        $result_q1 = mysqli_query($link, "SELECT MaloteID, Passaporte, Partsize, Travsize, Estado 
                                                                            FROM tblmalotes 
                                                                            WHERE Carga IS NULL 
                                                                            AND Estado IN (3, 4, 5, 6, 7) 
                                                                            AND Part_qual = 1 
                                                                            ORDER BY Part_length, Part_width, Part_thick, Passaporte ASC");
                                        
                                        if (mysqli_num_rows($result_q1) > 0) {
                                            $groupedMalotes_q1 = [];
                                            while ($row = mysqli_fetch_assoc($result_q1)) {
                                                $key = $row['Partsize'] . '|' . $row['Travsize'];
                                                if (!isset($groupedMalotes_q1[$key])) {
                                                    $groupedMalotes_q1[$key] = [];
                                                }
                                                $groupedMalotes_q1[$key][] = $row;
                                            }
                                            
                                            foreach ($groupedMalotes_q1 as $key => $malotes) {
                                                list($partsize, $travsize) = explode('|', $key);
                                                echo '<div class="malote-group">';
                                                echo '<div class="group-header d-flex align-items-start gap-2">';
                                                echo '<div class="d-flex align-items-start gap-2 flex-wrap">';
                                                echo '<input type="checkbox" class="select-all-q1" onclick="toggleSelectAllQ1(this)"> ';
                                                echo '<span class="badge bg-secondary">' . count($malotes) . '</span> ';
                                                echo '<span><strong>' . htmlspecialchars($partsize) . '</strong></span>';
                                                if ($travsize > 0) {
                                                    echo '<span><small>Trav: ' . htmlspecialchars($travsize) . '</small></span>';
                                                }
                                                echo '</div>';
                                                echo '<button type="button" class="btn btn-sm btn-toggle bi bi-caret-down-square ms-auto" onclick="toggleGroup(this)"></button>';
                                                echo '</div>';
                                                echo '<div class="group-body" style="display:none;">';
                                                echo '<table class="table table-striped table-hover table-bordered table-sm">';
                                                echo '<thead><tr><th><input type="checkbox" class="select-all-sub-q1" onclick="toggleSelectAllSubQ1(this)"></th><th>Passaporte</th><th>Estado</th></tr></thead>';
                                                echo '<tbody>';
                                                foreach ($malotes as $malote) {
                                                    $estado = (int)$malote['Estado'];
                                                    $cor_estado = ($estado >= 4 && $estado <= 7) ? 'estado-' . $estado : '';
                                                    $estado_nome = $estados_disponiveis[$estado] ?? $estado;
                                                    echo '<tr class="' . $cor_estado . '">';
                                                    echo '<td><input type="checkbox" name="malotes_to_add[]" value="' . $malote['MaloteID'] . '"></td>';
                                                    echo '<td>' . ($malote['Passaporte'] == 0 ? '-' : $malote['Passaporte']) . '</td>';
                                                    echo '<td>' . $estado_nome . '</td>';
                                                    echo '</tr>';
                                                }
                                                echo '</tbody></table></div></div>';
                                            }
                                        } else {
                                            echo '<div class="alert alert-info">Nenhum malote de 1ª qualidade disponível.</div>';
                                        }
                                        ?>
                                        <button type="submit" name="add_selected_to_carga" class="btn btn-success btn-add-malote mt-2">
                                            <i class="bi bi-arrow-right"></i> Adicionar Selecionados
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                        
                        <!-- COLUNA 2: Malotes de 2ª Qualidade -->
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-header bg-warning text-dark">
                                    <i class="bi bi-star-half"></i> 2ª Qualidade
                                    <span class="badge bg-dark text-white float-end" id="totalQ2">0</span>
                                </div>
                                <div class="card-body coluna-malotes">
                                    <form method="POST" action="" id="formAddMalotesQ2">
                                        <?php
                                        $result_q2 = mysqli_query($link, "SELECT MaloteID, Passaporte, Partsize, Travsize, Estado 
                                                                            FROM tblmalotes 
                                                                            WHERE Carga IS NULL 
                                                                            AND Estado IN (3, 4, 5, 6, 7) 
                                                                            AND Part_qual = 2 
                                                                            ORDER BY Part_length, Part_width, Part_thick, Passaporte ASC");
                                        
                                        if (mysqli_num_rows($result_q2) > 0) {
                                            $groupedMalotes_q2 = [];
                                            while ($row = mysqli_fetch_assoc($result_q2)) {
                                                $key = $row['Partsize'] . '|' . $row['Travsize'];
                                                if (!isset($groupedMalotes_q2[$key])) {
                                                    $groupedMalotes_q2[$key] = [];
                                                }
                                                $groupedMalotes_q2[$key][] = $row;
                                            }
                                            
                                            foreach ($groupedMalotes_q2 as $key => $malotes) {
                                                list($partsize, $travsize) = explode('|', $key);
                                                echo '<div class="malote-group">';
                                                echo '<div class="group-header d-flex align-items-start gap-2">';
                                                echo '<div class="d-flex align-items-start gap-2 flex-wrap">';
                                                echo '<input type="checkbox" class="select-all-q2" onclick="toggleSelectAllQ2(this)"> ';
                                                echo '<span class="badge bg-secondary">' . count($malotes) . '</span> ';
                                                echo '<span><strong>' . htmlspecialchars($partsize) . '</strong></span>';
                                                if ($travsize > 0) {
                                                    echo '<span><small>Trav: ' . htmlspecialchars($travsize) . '</small></span>';
                                                }
                                                echo '</div>';
                                                echo '<button type="button" class="btn btn-sm btn-toggle bi bi-caret-down-square ms-auto" onclick="toggleGroup(this)"></button>';
                                                echo '</div>';
                                                echo '<div class="group-body" style="display:none;">';
                                                echo '<table class="table table-striped table-hover table-bordered table-sm">';
                                                echo '<thead><tr><th><input type="checkbox" class="select-all-sub-q2" onclick="toggleSelectAllSubQ2(this)"></th><th>Passaporte</th><th>Estado</th></tr></thead>';
                                                echo '<tbody>';
                                                foreach ($malotes as $malote) {
                                                    $estado = (int)$malote['Estado'];
                                                    $cor_estado = ($estado >= 4 && $estado <= 7) ? 'estado-' . $estado : '';
                                                    $estado_nome = $estados_disponiveis[$estado] ?? $estado;
                                                    echo '<tr class="' . $cor_estado . '">';
                                                    echo '<td><input type="checkbox" name="malotes_to_add[]" value="' . $malote['MaloteID'] . '"></td>';
                                                    echo '<td>' . ($malote['Passaporte'] == 0 ? '-' : $malote['Passaporte']) . '</td>';
                                                    echo '<td>' . $estado_nome . '</td>';
                                                    echo '</tr>';
                                                }
                                                echo '</tbody></table></div></div>';
                                            }
                                        } else {
                                            echo '<div class="alert alert-info">Nenhum malote de 2ª qualidade disponível.</div>';
                                        }
                                        ?>
                                        <button type="submit" name="add_selected_to_carga" class="btn btn-warning btn-add-malote mt-2">
                                            <i class="bi bi-arrow-right"></i> Adicionar Selecionados
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                        
                        <!-- COLUNA 3: Malotes na Carga -->
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-header bg-primary text-white">
                                    <i class="bi bi-box"></i> Malotes na Carga
                                    <span class="badge bg-light text-dark float-end" id="totalCarga">0</span>
                                </div>
                                <div class="card-body coluna-malotes">
                                    <form method="POST" action="" id="formRemoveMalotes">
                                        <?php
                                        $result_carga = fetchMalotes($link, $cargaid_original);
                                        if (mysqli_num_rows($result_carga) > 0) {
                                            echo '<table class="table table-striped table-hover table-bordered table-sm">';
                                            echo '<thead><tr><th><input type="checkbox" class="select-all-remove" onclick="toggleSelectAllRemove(this)"></th><th>Passaporte</th><th>Madeira</th><th>Trav.</th><th>Qual.</th><th>Estado</th></tr></thead>';
                                            echo '<tbody>';
                                            while ($row = mysqli_fetch_array($result_carga, MYSQLI_ASSOC)) {
                                                $qualidade = $row["Part_qual"] == 1 ? '1ª' : '2ª';
                                                $estado = (int)$row['Estado'];
                                                $cor_estado = ($estado >= 4 && $estado <= 7) ? 'estado-' . $estado : '';
                                                $estado_nome = $estados_disponiveis[$estado] ?? $estado;
                                                echo '<tr class="' . $cor_estado . '">';
                                                echo '<td><input type="checkbox" name="malotes_to_remove[]" value="' . $row["MaloteID"] . '"></td>';
                                                echo '<td>' . ($row["Passaporte"] == 0 ? "-" : $row["Passaporte"]) . '</td>';
                                                echo '<td>' . $row["Partsize"] . '</td>';
                                                echo '<td>' . ($row["Travsize"] > 0 ? $row["Travsize"] : "-") . '</td>';
                                                echo '<td><span class="badge ' . ($qualidade == '1ª' ? 'bg-success' : 'bg-warning') . '">' . $qualidade . '</span></td>';
                                                echo '<td>' . $estado_nome . '</td>';
                                                echo '</tr>';
                                            }
                                            echo '</tbody></table>';
                                        } else {
                                            echo '<div class="alert alert-info">Nenhum malote nesta carga.</div>';
                                        }
                                        ?>
                                        <button type="submit" name="remove_selected_from_carga" class="btn btn-danger btn-add-malote mt-2">
                                            <i class="bi bi-arrow-left"></i> Remover Selecionados
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary" onclick="atualizarPagina()">
                        <i class="bi bi-arrow-clockwise"></i> Atualizar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
    function imprimirRelatorio(tipo) {
        var cargaId = null;
        var currentUrl = window.location.href;
        var match = currentUrl.match(/[?&]carga=(\d+)/);
        
        if (match) {
            cargaId = match[1];
        }
        
        if (!cargaId) {
            var hiddenField = document.getElementById('hidden_cargaid');
            if (hiddenField) {
                cargaId = hiddenField.value;
            }
        }
        
        if (!cargaId) {
            alert('Não foi possível identificar a carga');
            return false;
        }
        
        // var url = tipo === 'a5' ? 'cargareporta5.php?carga=' + cargaId : 'cargareporta4.php?carga=' + cargaId;
        var url = tipo === 'auto' ? 'cargareport.php?carga=' + cargaId : 'cargareporta4.php?carga=' + cargaId;
        window.open(url);
        return false;
    }
    
    function imprimirRelatorioCompleto() {
        var cargaId = document.getElementById('hidden_cargaid').value;
        if (!cargaId) {
            alert('Não foi possível identificar a carga');
            return false;
        }
        window.open('mergercarga.php?carga=' + cargaId);
        return false;
    }

    function abrirModalMalotes() {
        var myModal = new bootstrap.Modal(document.getElementById('modalMalotes'));
        myModal.show();
    }
    
    function atualizarPagina() {
        location.reload();
    }
    
    function toggleGroup(button) {
        const groupBody = button.closest('.group-header').nextElementSibling;
        if (groupBody.style.display === "none" || groupBody.style.display === "") {
            groupBody.style.display = "block";
            button.classList.remove('bi-caret-down-square');
            button.classList.add('bi-caret-up-square');
        } else {
            groupBody.style.display = "none";
            button.classList.remove('bi-caret-up-square');
            button.classList.add('bi-caret-down-square');
        }
    }

    // Selecionar todos da 1ª Qualidade
    function toggleSelectAllQ1(checkbox) {
        const groupBody = checkbox.closest('.malote-group').querySelector('.group-body');
        const checkboxes = groupBody.querySelectorAll('input[type="checkbox"][name="malotes_to_add[]"]');
        checkboxes.forEach((cb) => {
            cb.checked = checkbox.checked;
        });
    }
    
    function toggleSelectAllSubQ1(checkbox) {
        const groupBody = checkbox.closest('table').querySelector('tbody');
        const checkboxes = groupBody.querySelectorAll('input[type="checkbox"][name="malotes_to_add[]"]');
        checkboxes.forEach((cb) => {
            cb.checked = checkbox.checked;
        });
    }
    
    // Selecionar todos da 2ª Qualidade
    function toggleSelectAllQ2(checkbox) {
        const groupBody = checkbox.closest('.malote-group').querySelector('.group-body');
        const checkboxes = groupBody.querySelectorAll('input[type="checkbox"][name="malotes_to_add[]"]');
        checkboxes.forEach((cb) => {
            cb.checked = checkbox.checked;
        });
    }
    
    function toggleSelectAllSubQ2(checkbox) {
        const groupBody = checkbox.closest('table').querySelector('tbody');
        const checkboxes = groupBody.querySelectorAll('input[type="checkbox"][name="malotes_to_add[]"]');
        checkboxes.forEach((cb) => {
            cb.checked = checkbox.checked;
        });
    }
    
    // Selecionar todos para remover
    function toggleSelectAllRemove(checkbox) {
        const tableBody = checkbox.closest('table').querySelector('tbody');
        const checkboxes = tableBody.querySelectorAll('input[type="checkbox"][name="malotes_to_remove[]"]');
        checkboxes.forEach((cb) => {
            cb.checked = checkbox.checked;
        });
    }
    
    function changeCertColor(selectElement) {
        selectElement.classList.remove('select-highlight');
        if (selectElement.value > 1) {
            selectElement.classList.add('select-highlight');
        }
        Array.from(selectElement.options).forEach(option => {
            option.classList.remove('cert-highlight');
            if (option.value == selectElement.value && option.value > 1) {
                option.classList.add('cert-highlight');
            }
        });
    }
    
    // Contar malotes para os badges
    function contarMalotes() {
        // Contar 1ª Qualidade
        const q1 = document.querySelectorAll('#formAddMalotesQ1 input[name="malotes_to_add[]"]').length;
        document.getElementById('totalQ1').textContent = q1;
        
        // Contar 2ª Qualidade
        const q2 = document.querySelectorAll('#formAddMalotesQ2 input[name="malotes_to_add[]"]').length;
        document.getElementById('totalQ2').textContent = q2;
        
        // Contar na carga
        const carga = document.querySelectorAll('#formRemoveMalotes input[name="malotes_to_remove[]"]').length;
        document.getElementById('totalCarga').textContent = carga;
    }

    document.addEventListener('DOMContentLoaded', function() {
        const certSelect = document.getElementById('certificateSelect');
        if (certSelect && certSelect.value > 1) {
            certSelect.classList.add('select-highlight');
        }
        
        contarMalotes();
        
        <?php if ($mensagem_modal): ?>
            var myModal = new bootstrap.Modal(document.getElementById('modalMalotes'));
            myModal.show();
        <?php endif; ?>
    });
    </script>
</body>
</html>