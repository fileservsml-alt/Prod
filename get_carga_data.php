<?php
require_once "config.php";
checkAuth();

if (!isset($_GET['cargasid']) || !is_numeric($_GET['cargasid'])) {
    echo json_encode(['error' => 'Invalid CargasID']);
    exit;
}

$cargasid = intval($_GET['cargasid']);
$stmt = $link->prepare("SELECT * FROM tblcargas WHERE CargasID = ?");
$stmt->bind_param("i", $cargasid);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    echo json_encode($row);
} else {
    echo json_encode(['error' => 'No data found']);
}
$stmt->close();
?>
