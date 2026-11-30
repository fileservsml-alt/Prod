<?php
require_once "config.php";
checkAuth();
require_once __DIR__ . '/config.php';

$output = array('error' => false);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tbl_maloteid = intval($_POST['MaloteID'] ?? 0);

    if ($tbl_maloteid === 0) {
        $output['error'] = true;
        $output['message'] = 'Malote ID inválido.';
    } else {
        // SQL to delete the record
        $sql = "UPDATE tblmalotesnprod SET Estado = ? WHERE MaloteID = ?";
        $stmt = $link->prepare($sql);

        if ($stmt) {
            $estado = 0;
            $stmt->bind_param('ii', $estado, $tbl_maloteid);

            if ($stmt->execute()) {
                $output['message'] = 'Malote removido com sucesso.';
            } else {
                $output['error'] = true;
                $output['message'] = 'Erro ao remover o malote: ' . $stmt->error;
            }

            $stmt->close();
        } else {
            $output['error'] = true;
            $output['message'] = 'Erro ao preparar a query: ' . $link->error;
        }
    }
} else {
    $output['error'] = true;
    $output['message'] = 'Método errado.';
}

// Close the database connection
$link->close();

// Return JSON response
header('Content-Type: application/json');
echo json_encode($output);
?>