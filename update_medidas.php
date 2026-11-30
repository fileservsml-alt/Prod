<?php
// Initialize the session
require_once "config.php";
checkAuth();

// Definir a tabela
//$tbl = "tblmalotes";
$tbl = "tblmalotesnprod";

// Verificar a conexão
if ($link->connect_error) {
    die("Falha na conexão: " . $link->connect_error);
}

// Iniciar transação para garantir integridade dos dados
$link->begin_transaction();

try {
    // Consulta SQL para buscar os dados
    $sql = "SELECT * FROM {$tbl}";
    $result = $link->query($sql);

    if ($result === false) {
        throw new Exception("Erro na consulta SQL: " . $link->error);
    }

    if ($result->num_rows > 0) {
        // Preparar a declaração de atualização uma única vez fora do loop
        $update_sql = "UPDATE {$tbl} SET Partsize = ?, Travsize = ?, Mal_Partsize = ?, Mal_Travsize = ?, medida_part = ?, medida_trav = ? WHERE MaloteID = ?";
        $stmt = $link->prepare($update_sql);

        if ($stmt === false) {
            throw new Exception("Erro ao preparar a consulta: " . $link->error);
        }

        // Loop para atualizar os registros
        while ($row = $result->fetch_assoc()) {
            $maloteid = $row['MaloteID'];

            // Tratar valores nulos ou vazios
            $part_qual = $row['Part_qual'] ?? '';
            $part_num = $row['Part_num'] ?? 0;
            $part_length = $row['Part_length'] ?? '';
            $part_width = $row['Part_width'] ?? '';
            $part_thick = $row['Part_thick'] ?? '';

            $trav_qual = $row['Trav_qual'] ?? '';
            $trav_num = $row['Trav_num'] ?? 0;
            $trav_length = $row['Trav_length'] ?? '';
            $trav_width = $row['Trav_width'] ?? '';
            $trav_thick = $row['Trav_thick'] ?? '';

            // Construir strings formatadas
            $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
            $travsize = ($trav_num > 0) ? "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª" : "";

            $malpartsize = "{$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
            $maltravsize = ($trav_num > 0) ? "{$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª" : "";

            $medida_part = "{$part_length}X{$part_width}X{$part_thick}";
            $medida_trav = ($trav_num > 0) ? "{$trav_length}X{$trav_width}X{$trav_thick}" : "";


            // Verificar os valores antes de executar a atualização
            echo "Atualizando MaloteID $maloteid: $partsize | $travsize<br>";

            // Bind dos parâmetros (corrigido para 5 parâmetros)
            $stmt->bind_param('ssssssi', $partsize, $travsize, $malpartsize, $maltravsize, $medida_part, $medida_trav, $maloteid);

            // Executar a atualização
            if (!$stmt->execute()) {
                throw new Exception("Erro ao atualizar o registro ID: " . $maloteid . " - Erro: " . $stmt->error);
            }

            echo "Registro atualizado com sucesso! ID: " . $maloteid . "<br>";
        }

        // Fechar a declaração
        $stmt->close();
        
        // Commit da transação se tudo ocorrer bem
        $link->commit();
        echo "<br>Todas as atualizações foram concluídas com sucesso!";
    } else {
        echo "Nenhum registro encontrado.<br>";
    }
} catch (Exception $e) {
    // Rollback em caso de erro
    $link->rollback();
    die("<br>Erro durante a execução: " . $e->getMessage());
} finally {
    // Fechar a conexão
    $link->close();
}
?>