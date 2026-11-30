<?php
// Endpoint AJAX chamado a partir de calendarionprod.php
// Cancela a nota de produção e a carga associada (Estado = 0 em ambas),
// reutilizando as funções já existentes updateNprodState / updateCargadState.

require_once "config.php";
require_once "functions.php";
checkAuth();

header('Content-Type: application/json; charset=utf-8');

$nprodid = filter_input(INPUT_POST, 'nprodid', FILTER_VALIDATE_INT);

if (!$nprodid || $nprodid <= 0) {
    echo json_encode(['success' => false, 'error' => 'NprodID inválido']);
    exit;
}

updateNprodState($link, $nprodid, 0);
updateCargadState($link, $nprodid, 0);

echo json_encode(['success' => true, 'nprodid' => $nprodid]);
exit;
