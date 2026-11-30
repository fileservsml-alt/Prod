<?php
require_once "config.php";
checkAuth();

if (isset($_REQUEST["term"])) {
    $nome = $_REQUEST["term"];
    
    // Verifica se foi solicitado filtro por estado ativo
    $estado_filter = isset($_REQUEST["filter"]) && $_REQUEST["filter"] == 'active' ? " AND Estado = 1" : "";
    
    $sql = "SELECT * FROM tblclientes WHERE (Nome LIKE ? OR Abreviado LIKE ?)" . $estado_filter . " LIMIT 10";

    if ($stmt = mysqli_prepare($link, $sql)) {
        mysqli_stmt_bind_param($stmt, "ss", $param_term, $param_term);
        $param_term = "%" . $nome . "%";

        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);
            if (mysqli_num_rows($result) > 0) {
                while ($row = mysqli_fetch_array($result, MYSQLI_ASSOC)) {
                    echo "<p>" . $row["Nome"] . "</p>";
                }
            } else {
                echo "<p>Nenhum resultado encontrado</p>";
            }
        } else {
            echo "ERRO: Não foi possível executar o comando $sql. " . mysqli_error($link);
        }
    }
    mysqli_stmt_close($stmt);
}
mysqli_close($link);
?>