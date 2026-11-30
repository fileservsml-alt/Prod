<?php
require_once __DIR__ . '/config.php';
require_once "config.php";
checkAuth();

header('Content-Type: application/json');

if (isset($_GET['fabrica']) && is_numeric($_GET['fabrica'])) {
    $fabricaID = intval($_GET['fabrica']);
    
    $sql = "SELECT linhaID, Linha FROM tbllinha WHERE fabrica = ? ORDER BY Linha";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $fabricaID);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $linhas = [];
    while ($row = $result->fetch_assoc()) {
        $linhas[] = $row;
    }
    $stmt->close();
    
    echo json_encode(['success' => true, 'linhas' => $linhas]);
} else {
    echo json_encode(['success' => false, 'message' => 'Fábrica não especificada']);
}
?>