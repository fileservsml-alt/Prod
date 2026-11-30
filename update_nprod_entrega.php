<?php
// Endpoint AJAX chamado a partir de calendarionprod.php
// Ações suportadas:
//   action=set   -> grava DataEntrega (formato Y-m-d) para um NprodID
//   action=clear -> remove (NULL) a DataEntrega de um NprodID

require_once "config.php";
checkAuth();

header('Content-Type: application/json; charset=utf-8');

$action  = $_POST['action'] ?? '';
$nprodid = filter_input(INPUT_POST, 'nprodid', FILTER_VALIDATE_INT);

if (!$nprodid || $nprodid <= 0) {
    echo json_encode(['success' => false, 'error' => 'NprodID inválido']);
    exit;
}

if ($action === 'set') {

    $dataentrega = trim($_POST['dataentrega'] ?? '');

    // Valida formato Y-m-d (o que o FullCalendar envia em startStr para eventos allDay)
    $d = DateTime::createFromFormat('Y-m-d', $dataentrega);
    if (!$d || $d->format('Y-m-d') !== $dataentrega) {
        echo json_encode(['success' => false, 'error' => 'Data inválida']);
        exit;
    }

    $sql = "UPDATE tblnprod SET DataEntrega = ? WHERE NprodID = ? AND Estado = 1";
    if ($stmt = mysqli_prepare($link, $sql)) {
        mysqli_stmt_bind_param($stmt, "si", $dataentrega, $nprodid);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        echo json_encode(['success' => (bool)$ok, 'nprodid' => $nprodid, 'dataentrega' => $dataentrega]);
    } else {
        echo json_encode(['success' => false, 'error' => mysqli_error($link)]);
    }

} elseif ($action === 'clear') {

    $sql = "UPDATE tblnprod SET DataEntrega = NULL WHERE NprodID = ? AND Estado = 1";
    if ($stmt = mysqli_prepare($link, $sql)) {
        mysqli_stmt_bind_param($stmt, "i", $nprodid);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        echo json_encode(['success' => (bool)$ok, 'nprodid' => $nprodid]);
    } else {
        echo json_encode(['success' => false, 'error' => mysqli_error($link)]);
    }

} else {
    echo json_encode(['success' => false, 'error' => 'Ação desconhecida']);
}

exit;
