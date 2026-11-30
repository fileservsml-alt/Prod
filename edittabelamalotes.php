<?php
require_once "config.php";
checkAuth();

$output = ['error' => false];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tbl_maloteid = intval($_POST['MaloteID'] ?? 0);
    $tbl_qty = intval($_POST['quantidade'] ?? 0);
    $tbl_segunda = intval($_POST['segunda'] ?? 0);
    $tbl_maxsegunda = intval($_POST['maxsegunda'] ?? 0);
    $tbl_part_num = intval($_POST['part_num'] ?? 0);
    $tbl_part_length = intval($_POST['part_length'] ?? 0);
    $tbl_part_width = intval($_POST['part_width'] ?? 0);
    $tbl_part_thick = intval($_POST['part_thick'] ?? 0);
    $tbl_trav_qual = intval($_POST['trav_qual'] ?? 0);
    $tbl_trav_num = intval($_POST['trav_num'] ?? 0);
    $tbl_trav_length = intval($_POST['trav_length'] ?? 0);
    $tbl_trav_width = intval($_POST['trav_width'] ?? 0);
    $tbl_trav_thick = intval($_POST['trav_thick'] ?? 0);
    $tbl_peso = intval($_POST['peso'] ?? 0);

    if ($tbl_maloteid === 0) {
        $output['error'] = true;
        $output['message'] = 'ID inválido';
        echo json_encode($output);
        exit;
    }
    // Construção de strings para Partsize, Travsize
    $tbl_partsize = "{$tbl_part_num}p {$tbl_part_length}X{$tbl_part_width}X{$tbl_part_thick} 1ª";
    $tbl_travsize = $tbl_trav_num > 0 ? "{$tbl_trav_num}p {$tbl_trav_length}X{$tbl_trav_width}X{$tbl_trav_thick} {$tbl_trav_qual}ª" : "";

    $tbl_malpartsize = "{$tbl_part_length}X{$tbl_part_width}X{$tbl_part_thick} 1ª";
    $tbl_maltravsize = $tbl_trav_num > 0 ? "{$tbl_trav_length}X{$tbl_trav_width}X{$tbl_trav_thick} {$tbl_trav_qual}ª" : "";

    $tbl_medida_part = "{$tbl_part_length}X{$tbl_part_width}X{$tbl_part_thick}";
    $tbl_medida_trav = $tbl_trav_num > 0 ? "{$tbl_trav_length}X{$tbl_trav_width}X{$tbl_trav_thick}" : "";

    $tbl_cubico = $tbl_qty * ($tbl_part_num * $tbl_part_length * $tbl_part_width * $tbl_part_thick + 
                   $tbl_trav_num * $tbl_trav_length * $tbl_trav_width * $tbl_trav_thick);
    

    $sql = "UPDATE tblmalotesnprod 
            SET Qty = ?, segunda = ?, maxsegunda = ?, 
                Part_num = ?, Part_length = ?, Part_width = ?, Part_thick = ?, 
                Trav_qual = ?, Trav_num = ?, Trav_length = ?, Trav_width = ?, Trav_thick = ?, peso = ?, cubico = ?, 
                Partsize = ?, Travsize = ?, Mal_Partsize = ?, Mal_Travsize = ?,
                medida_part = ?, medida_trav = ?, 
                edited_by = ?, edited_at = ? 
            WHERE MaloteID = ?";

    $stmt = mysqli_prepare($link, $sql);

    if (!$stmt) {
        $output['error'] = true;
        $output['message'] = 'Erro ao preparar consulta: ' . mysqli_error($link);
        echo json_encode($output);
        exit;
    }
    
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
    
    mysqli_stmt_bind_param(
        $stmt,
        'iiiiiiiiiiiiiissssssssi',
        $tbl_qty,
        $tbl_segunda,
        $tbl_maxsegunda,
        $tbl_part_num,
        $tbl_part_length,
        $tbl_part_width,
        $tbl_part_thick,
        $tbl_trav_qual,
        $tbl_trav_num,
        $tbl_trav_length,
        $tbl_trav_width,
        $tbl_trav_thick,
        $tbl_peso,
        $tbl_cubico,
        $tbl_partsize,
        $tbl_travsize,
        $tbl_malpartsize,
        $tbl_maltravsize,
        $tbl_medida_part,
        $tbl_medida_trav,
        $username,
        $currentTime,
        $tbl_maloteid
    );

    if (mysqli_stmt_execute($stmt)) {
        $output['message'] = 'Atualizado com sucesso';
        $output['malote'] = [
            'Qty' => $tbl_qty,
            'segunda' => $tbl_segunda,
            'maxsegunda' => $tbl_maxsegunda,
            'Part_num' => $tbl_part_num,
            'Part_length' => $tbl_part_length,
            'Part_width' => $tbl_part_width,
            'Part_thick' => $tbl_part_thick,
            'Trav_qual' => $tbl_trav_qual,
            'Trav_num' => $tbl_trav_num,
            'Trav_length' => $tbl_trav_length,
            'Trav_width' => $tbl_trav_width,
            'Trav_thick' => $tbl_trav_thick,
            'peso' => $tbl_peso,
            'cubico' => $tbl_cubico
        ];
    } else {
        $output['error'] = true;
        $output['message'] = 'Erro ao executar: ' . mysqli_error($link);
    }

    mysqli_stmt_close($stmt);
} else {
    $output['error'] = true;
    $output['message'] = 'Método inválido';
}

mysqli_close($link);

header('Content-Type: application/json');
echo json_encode($output);
?>