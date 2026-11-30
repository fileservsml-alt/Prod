<?php
// Endpoint AJAX chamado a partir de calendarionprod.php
// Atribui uma linha de produção (tbllinhas.LinhaID) a uma nota de produção

require_once "config.php";
checkAuth();

header('Content-Type: application/json; charset=utf-8');

$nprodid = filter_input(INPUT_POST, 'nprodid', FILTER_VALIDATE_INT);
$linhaid = filter_input(INPUT_POST, 'linhaid', FILTER_VALIDATE_INT);

if (!$nprodid || $nprodid <= 0 || !$linhaid || $linhaid <= 0) {
    echo json_encode(['success' => false, 'error' => 'Parâmetros inválidos']);
    exit;
}

// Confirma que a linha existe
$sql = "SELECT LinhaID FROM tbllinha WHERE LinhaID = ?";
if ($stmt = mysqli_prepare($link, $sql)) {
    mysqli_stmt_bind_param($stmt, "i", $linhaid);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    if (mysqli_stmt_num_rows($stmt) !== 1) {
        mysqli_stmt_close($stmt);
        echo json_encode(['success' => false, 'error' => 'Linha inválida']);
        exit;
    }
    mysqli_stmt_close($stmt);
}

$sql = "UPDATE tblnprod SET Linha = ? WHERE NprodID = ? AND Estado = 1";
if ($stmt = mysqli_prepare($link, $sql)) {
    mysqli_stmt_bind_param($stmt, "ii", $linhaid, $nprodid);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    echo json_encode(['success' => (bool)$ok, 'nprodid' => $nprodid, 'linhaid' => $linhaid]);
} else {
    echo json_encode(['success' => false, 'error' => mysqli_error($link)]);
}

exit;
