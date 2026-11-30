<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/config.php';
require_once "config.php";
require_once "reports/tfpdf.php";

// Verificar se o autoload existe
if (!file_exists("reports/fpdi/autoload.php")) {
    die("ERRO: Ficheiro autoload.php não encontrado em reports/fpdi/autoload.php");
}

require_once "reports/fpdi/autoload.php";

// Verificar se a classe existe
if (!class_exists('setasign\Fpdi\Fpdi')) {
    die("ERRO: Classe Fpdi não encontrada");
}

echo "Tudo certo! FPDI carregado com sucesso.<br>";

// Testar criação de PDF simples
try {
    $pdf = new setasign\Fpdi\Fpdi();
    $pdf->AddPage();
    $pdf->SetFont('Arial', 'B', 16);
    $pdf->Cell(40, 10, 'Teste FPDI!');
    $pdf->Output('I', 'teste.pdf');
} catch (Exception $e) {
    die("Erro ao criar PDF: " . $e->getMessage());
}
?>