<?php
require_once "config.php";
checkAuth();

$sql = "SELECT ClienteID, Nome FROM tblclientes WHERE Estado = 1 ORDER BY ClienteID DESC LIMIT 10";
$result = $link->query($sql);

if($result->num_rows > 0) {
    echo "<div class='p-2 text-muted'><small>Clientes recentes:</small></div>";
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
?>