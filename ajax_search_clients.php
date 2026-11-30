<?php
require_once "config.php";
checkAuth();

if(isset($_GET['term'])) {
    $searchTerm = '%' . $_GET['term'] . '%';
    $sql = "SELECT ClienteID, Nome FROM tblclientes WHERE Nome LIKE ? AND Estado = 1 ORDER BY Nome LIMIT 20";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("s", $searchTerm);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if($result->num_rows > 0) {
        while($row = $result->fetch_assoc()) {
            echo "<div class='p-2 border-bottom client-item' 
                     onclick='selectClient(" . $row['ClienteID'] . ", \"" . htmlspecialchars($row['Nome']) . "\")'
                     style='cursor: pointer;'>
                    <strong>" . htmlspecialchars($row['Nome']) . "</strong>
                  </div>";
        }
    } else {
        echo "<div class='p-3 text-muted'>Nenhum cliente encontrado</div>";
    }
}
?>