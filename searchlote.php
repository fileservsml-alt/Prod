<?php
// Initialize the session
require_once "config.php";
checkAuth();
require_once __DIR__ . '/config.php';

if (isset($_REQUEST["term"])) {
    $lote = $_REQUEST["term"]; // Recebe o termo de pesquisa corretamente

    // Prepare a select statement
    $sql = "SELECT * FROM tbllotes WHERE Lote LIKE ? LIMIT 5";

    if ($stmt = mysqli_prepare($link, $sql)) {
        // Bind variables to the prepared statement as parameters
        mysqli_stmt_bind_param($stmt, "s", $param_term);

        // Set parameters
        $param_term = $lote . "%"; // O nome será pesquisado parcialmente

        // Attempt to execute the prepared statement
        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);

            // Check number of rows in the result set
            if (mysqli_num_rows($result) > 0) {
                // Fetch result rows as an associative array
                while ($row = mysqli_fetch_array($result, MYSQLI_ASSOC)) {
                    echo "<p>" . $row["Lote"] . "</p>";
                }
            } else {
                echo "<p>Nenhum resultado encontrado</p>";
            }
        } else {
            echo "ERRO: Não foi possível executar o comando $sql. " . mysqli_error($link);
        }
    }

    // Close statement
    mysqli_stmt_close($stmt);
}

// Close connection
mysqli_close($link);
?>