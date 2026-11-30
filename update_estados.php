<?php
require_once 'config.php';

function updateEstadoMalotes($link, $maloteid, $estado){
    $sql = "UPDATE tblmalotes SET Estado = ? WHERE maloteID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("ii", $estado, $maloteid);
    $stmt->execute();
    $stmt->close();
}

function updateEstadoCargas($link, $cargaid, $estado){
    $sql = "UPDATE tblmalotes SET Estado = ? WHERE cargasID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("ii", $estado, $cargaid);
    $stmt->execute();
    $stmt->close();
}
?>