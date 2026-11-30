<?php
require_once "config.php";
checkAuth();

header('Content-Type: application/json');

// Fazer JOIN com a tabela de clientes para obter o nome
$sql = "SELECT c.CargasID, c.Carga, c.Cliente, 
               COALESCE(cl.Abreviado, cl.Nome) as Cliente
        FROM tblcargas c
        LEFT JOIN tblclientes cl ON c.Cliente = cl.ClienteID
        WHERE c.Estado = 1 
        ORDER BY c.CargasID DESC";

$result = mysqli_query($link, $sql);

$cargas = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $cargas[] = $row;
    }
}

echo json_encode($cargas);