<?php
require_once __DIR__ . '/config.php';
require_once 'config.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Teste de Estrutura da Tabela rolaria</h2>";

// Verificar conexão MSSQL
if (!$linknet) {
    die("Erro na conexão MSSQL");
}

echo "<h3>Conexão MSSQL OK</h3>";

// Listar colunas da tabela
$sql = "SELECT COLUMN_NAME, DATA_TYPE 
        FROM INFORMATION_SCHEMA.COLUMNS 
        WHERE TABLE_NAME = 'rolaria' 
        ORDER BY ORDINAL_POSITION";

$result = sqlsrv_query($linknet, $sql);

if ($result === false) {
    die("Erro ao listar colunas: " . print_r(sqlsrv_errors(), true));
}

echo "<h3>Estrutura da tabela rolaria:</h3>";
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Nome da Coluna</th><th>Tipo de Dado</th></tr>";

while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
    echo "<tr>";
    echo "<td>" . $row['COLUMN_NAME'] . "</td>";
    echo "<td>" . $row['DATA_TYPE'] . "</td>";
    echo "</tr>";
}
echo "</table>";

// Contar registros não processados
echo "<h3>Registros não processados:</h3>";

// Tentar diferentes formas de verificar Processado
$sql_count = "SELECT COUNT(*) as total FROM rolaria WHERE ISNULL(Processado, 0) = 0";
$count_result = sqlsrv_query($linknet, $sql_count);

if ($count_result === false) {
    echo "Erro ao contar registros: " . print_r(sqlsrv_errors(), true) . "<br>";
    
    // Tentar sem a coluna Processado
    $sql_count2 = "SELECT COUNT(*) as total FROM rolaria";
    $count_result2 = sqlsrv_query($linknet, $sql_count2);
    
    if ($count_result2 !== false) {
        $row = sqlsrv_fetch_array($count_result2, SQLSRV_FETCH_ASSOC);
        echo "Total de registros na tabela: " . $row['total'] . "<br>";
        echo "<strong style='color:orange;'>A coluna 'Processado' pode não existir na tabela!</strong><br>";
    }
} else {
    $row = sqlsrv_fetch_array($count_result, SQLSRV_FETCH_ASSOC);
    echo "Total de registros não processados: " . $row['total'] . "<br>";
}

// Mostrar alguns registros de exemplo
echo "<h3>Exemplo de registros (primeiros 5):</h3>";

$sql_sample = "SELECT TOP 5 * FROM rolaria";
$sample_result = sqlsrv_query($linknet, $sql_sample);

if ($sample_result !== false) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr>";
    
    // Cabeçalho
    $first_row = sqlsrv_fetch_array($sample_result, SQLSRV_FETCH_ASSOC);
    foreach ($first_row as $key => $value) {
        echo "<th>$key</th>";
    }
    echo "</tr>";
    
    // Dados
    echo "<tr>";
    foreach ($first_row as $key => $value) {
        if (is_object($value)) {
            $value = $value->format('Y-m-d H:i:s');
        }
        echo "<td>" . htmlspecialchars($value) . "</td>";
    }
    echo "</tr>";
    
    // Próximos registros
    while ($row = sqlsrv_fetch_array($sample_result, SQLSRV_FETCH_ASSOC)) {
        echo "<tr>";
        foreach ($row as $value) {
            if (is_object($value)) {
                $value = $value->format('Y-m-d H:i:s');
            }
            echo "<td>" . htmlspecialchars($value) . "</td>";
        }
        echo "</tr>";
    }
    echo "</table>";
}

echo "<br><br>";
echo "<a href='importar_rolaria.php' class='btn btn-primary'>Voltar</a>";
?>