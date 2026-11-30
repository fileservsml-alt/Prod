<?php
// Endpoint AJAX chamado a partir de calendarionprod.php
// Marca uma nota de produção como planeada e atribui-lhe o próximo número
// sequencial do ano atual (reinicia todos os anos), construindo as strings
// Nprod ("NP {ano}/{num}") e Carga ("CRG {ano}/{num}"), tal como em editarnprod.php.

require_once "config.php";
require_once "functions.php";
checkAuth();

header('Content-Type: application/json; charset=utf-8');

$nprodid = filter_input(INPUT_POST, 'nprodid', FILTER_VALIDATE_INT);

if (!$nprodid || $nprodid <= 0) {
    echo json_encode(['success' => false, 'error' => 'NprodID inválido']);
    exit;
}

$username = $_SESSION['username'] ?? 'Unknown User';
$currentTime = date('Y-m-d H:i:s');
$currentYear = (int) date('Y');

$link->begin_transaction();
try {
    // Obtém o próximo número sequencial disponível para o ano atual (reinicia todos os anos)
    $sqlMax = "SELECT MAX(NumNprod) AS MaxNum FROM tblnprod WHERE YEAR(Data) = ?";
    $stmtMax = $link->prepare($sqlMax);
    $stmtMax->bind_param("i", $currentYear);
    $stmtMax->execute();
    $resMax = $stmtMax->get_result();
    $rowMax = $resMax->fetch_assoc();
    $stmtMax->close();

    $novoNum = (int)($rowMax['MaxNum'] ?? 0) + 1;

    $formattedNprod = "NP {$currentYear}/{$novoNum}";
    $formattedCarga = "CRG {$currentYear}/{$novoNum}";

    $sqlNprod = "UPDATE tblnprod
                 SET planeada = 1, NumNprod = ?, Nprod = ?, edited_by = ?, edited_at = ?
                 WHERE NprodID = ? AND Estado = 1";
    $stmtNprod = $link->prepare($sqlNprod);
    if (!$stmtNprod) {
        throw new Exception("Erro na preparação do UPDATE tblnprod: " . $link->error);
    }
    $stmtNprod->bind_param("isssi", $novoNum, $formattedNprod, $username, $currentTime, $nprodid);
    if (!$stmtNprod->execute()) {
        throw new Exception("Erro ao atualizar a nota de produção: " . $stmtNprod->error);
    }
    $stmtNprod->close();

    $sqlCarga = "UPDATE tblcargas SET Carga = ? WHERE Nprod = ?";
    $stmtCarga = $link->prepare($sqlCarga);
    if (!$stmtCarga) {
        throw new Exception("Erro na preparação do UPDATE tblcargas: " . $link->error);
    }
    $stmtCarga->bind_param("si", $formattedCarga, $nprodid);
    if (!$stmtCarga->execute()) {
        throw new Exception("Erro ao atualizar a carga: " . $stmtCarga->error);
    }
    $stmtCarga->close();

    $link->commit();
    echo json_encode([
        'success'  => true,
        'nprodid'  => $nprodid,
        'numnprod' => $novoNum,
        'nprod'    => $formattedNprod,
        'carga'    => $formattedCarga
    ]);
} catch (Exception $e) {
    $link->rollback();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

exit;
