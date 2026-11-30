<?php
require_once "config.php";
checkAuth();
require_once __DIR__ . '/config.php';

if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header("HTTP/1.1 401 Unauthorized");
    exit;
}

function getNextAvailableNumNprod($link) {
    $currentYear = date('Y');
    $stmt = $link->prepare("SELECT MAX(NumNprod) as max_num FROM tblnprod WHERE YEAR(Data) = ?");
    $stmt->bind_param("s", $currentYear);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    return ($row['max_num'] ?? 0) + 1;
}

header('Content-Type: application/json');
echo json_encode(['nextNum' => getNextAvailableNumNprod($link)]);
?>