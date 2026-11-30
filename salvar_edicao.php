<?php
require_once "config.php";
checkAuth();

if ($_SERVER["REQUEST_METHOD"] == "POST" && !empty($_POST['ids'])) {
    // Validate and sanitize input
    $ids = array_map('intval', $_POST['ids']);
    $updatedCount = 0;

    // Prepare the query outside the loop for better performance
    $query = "UPDATE tblmalotes SET 
                Estado = ?, 
                Obs = ?, 
                Part_num = ?, 
                Part_length = ?, 
                Part_width = ?, 
                Part_thick = ?, 
                Part_qual = ?, 
                Trav_num = ?, 
                Trav_length = ?, 
                Trav_width = ?, 
                Trav_thick = ?, 
                Trav_qual = ?, 
                Partsize = ?, 
                Mal_Partsize = ?, 
                medida_part = ?,
                Travsize = ?, 
                Mal_Travsize = ?, 
                medida_trav = ?,
                edited_by = ?, 
                edited_at = ?,
                Carga = ?,
                NProd = ?,
                Lote = ?
              WHERE MaloteID = ?";

    $stmt = $link->prepare($query);
    if (!$stmt) {
        die("Erro na preparação da query: " . $link->error);
    }

    // Begin transaction
    $link->begin_transaction();

    try {
        foreach ($ids as $id) {
            $estado = intval($_POST['Estado'][$id] ?? 0);
            $obs = trim($_POST['Obs'][$id] ?? '');

            $part_num = intval($_POST['Part_num'][$id] ?? 0);
            $part_length = intval($_POST['Part_length'][$id] ?? 0);
            $part_width = intval($_POST['Part_width'][$id] ?? 0);
            $part_thick = intval($_POST['Part_thick'][$id] ?? 0);
            $part_qual = intval($_POST['Part_qual'][$id] ?? 0);
            $trav_num = intval($_POST['Trav_num'][$id] ?? 0);
            
            // Generate composite values
            if ($part_qual == 1){
                $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick}";
            } else {
                $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
            }
            $mal_partsize = "{$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
            $medida_part = "{$part_length}X{$part_width}X{$part_thick}";

            // Handle traveler data
            if ($trav_num != 0) {
                $trav_length = intval($_POST['Trav_length'][$id] ?? 0);
                $trav_width = intval($_POST['Trav_width'][$id] ?? 0);
                $trav_thick = intval($_POST['Trav_thick'][$id] ?? 0);
                $trav_qual = intval($_POST['Trav_qual'][$id] ?? 0);
                if ($trav_qual == 1){
                    $travsize = "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick}";
                } else {
                    $travsize = "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª";
                }
                $mal_travsize = "{$trav_length}X{$part_width}X{$trav_thick} {$trav_qual}ª";
                $medida_trav = "{$trav_length}X{$trav_width}X{$trav_thick}";
            } else {
                $trav_num = $trav_length = $trav_width = $trav_thick = $trav_qual = null;
                $travsize = $mal_travsize = $medida_trav = '';
            }

            // Handle Carga and NProd based on estado
            if ($estado == 0 && (float)$passaporte <= 0) {
                // Reset Carga, NProd, and Lote when estado is 0 AND passaporte is not positive (>0)
                $carga = null;
                $nprod = null;
                $lote = null;
            } else {
                // For other estados or when passaporte is positive (>0), preserve the existing values from database
                $existing_data_query = "SELECT Carga, NProd, Lote FROM tblmalotes WHERE MaloteID = ?";
                $existing_stmt = $link->prepare($existing_data_query);
                $existing_stmt->bind_param("i", $id);
                $existing_stmt->execute();
                $existing_stmt->bind_result($existing_carga, $existing_nprod, $existing_lote);
                $existing_stmt->fetch();
                $existing_stmt->close();
                
                $carga = $existing_carga;
                $nprod = $existing_nprod;
                $lote = $existing_lote;
            }

            // Get user info and timestamp
            $username = $_SESSION['username'] ?? 'Unknown User';
            $currentTime = date('Y-m-d H:i:s');

            // Bind parameters and execute
            $stmt->bind_param(
                "isiiiiiiiiiissssssssiiii", 
                $estado, $obs, 
                $part_num, $part_length, $part_width, $part_thick, $part_qual, 
                $trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual, 
                $partsize, $mal_partsize, $medida_part, 
                $travsize, $mal_travsize, $medida_trav, 
                $username, $currentTime,
                $carga, $nprod, $lote,
                $id
            );

            if (!$stmt->execute()) {
                throw new Exception("Erro ao atualizar o registro ID $id: " . $stmt->error);
            }

            $updatedCount++;
        }

        // Commit transaction
        $link->commit();

        // Set success message
        $_SESSION['success_message'] = "{$updatedCount} registros atualizados com sucesso!";
        
        // Redirect to listing page
        header("Location: editarmalote.php");
        exit;

    } catch (Exception $e) {
        // Rollback transaction on error
        $link->rollback();
        die("Erro durante a atualização: " . $e->getMessage());
    }
} else {
    die("Nenhum dado recebido para atualização.");
}
?>