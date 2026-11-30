<?php
require_once __DIR__ . '/config.php';
require_once "config.php";

// Verificar se o utilizador está autenticado
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}

// Obter parâmetros
$ficheiroid = isset($_GET['ficheiroid']) ? intval($_GET['ficheiroid']) : 0;
$loteid = isset($_GET['loteid']) ? intval($_GET['loteid']) : 0;

// Validar parâmetros
if ($ficheiroid == 0 || $loteid == 0) {
    die("Parâmetros inválidos. Ficheiro não encontrado.");
}

// Buscar informações do ficheiro
$sql = "SELECT f.FicheiroID, f.LoteID, f.CaminhoFicheiro, f.NomeFicheiro, f.Extensao, f.Status, f.TipoFicheiro,
               l.Lote as LoteNome
        FROM tbllote_ficheiros f
        INNER JOIN tbllotes l ON f.LoteID = l.LoteID
        WHERE f.FicheiroID = ? AND f.LoteID = ? AND f.Status = 1";
$stmt = mysqli_prepare($link, $sql);
mysqli_stmt_bind_param($stmt, "ii", $ficheiroid, $loteid);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

// Verificar se o ficheiro existe e está ativo
if (!$row) {
    // Verificar se o ficheiro existe mas está inativo
    $sql_inactive = "SELECT f.FicheiroID, f.LoteID, f.CaminhoFicheiro, f.NomeFicheiro, f.Status,
                            l.Lote as LoteNome
                     FROM tbllote_ficheiros f
                     INNER JOIN tbllotes l ON f.LoteID = l.LoteID
                     WHERE f.FicheiroID = ? AND f.LoteID = ?";
    $stmt = mysqli_prepare($link, $sql_inactive);
    mysqli_stmt_bind_param($stmt, "ii", $ficheiroid, $loteid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row_inactive = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    if ($row_inactive) {
        die("Este ficheiro está desativado e não pode ser descarregado.");
    } else {
        die("Ficheiro não encontrado.");
    }
}

// Verificar se o ficheiro existe fisicamente
if (!file_exists($row['CaminhoFicheiro'])) {
    die("Ficheiro não encontrado no servidor.");
}

// Registrar o download (opcional - para estatísticas)
$username = $_SESSION['username'] ?? 'Unknown User';
$currentTime = date('Y-m-d H:i:s');
$ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

// Opcional: Criar tabela para registar downloads
/*
CREATE TABLE tbllote_downloads (
    DownloadID INT PRIMARY KEY AUTO_INCREMENT,
    FicheiroID INT NOT NULL,
    LoteID INT NOT NULL,
    Username VARCHAR(100),
    IPAddress VARCHAR(50),
    DownloadedAt DATETIME,
    FOREIGN KEY (FicheiroID) REFERENCES tbllote_ficheiros(FicheiroID),
    FOREIGN KEY (LoteID) REFERENCES tbllotes(LoteID)
);
*/

// Se quiser registar downloads, descomente o código abaixo:
/*
$sql_log = "INSERT INTO tbllote_downloads (FicheiroID, LoteID, Username, IPAddress, DownloadedAt) 
            VALUES (?, ?, ?, ?, ?)";
$stmt = mysqli_prepare($link, $sql_log);
mysqli_stmt_bind_param($stmt, "iisss", $ficheiroid, $loteid, $username, $ip_address, $currentTime);
mysqli_stmt_execute($stmt);
mysqli_stmt_close($stmt);
*/

// Determinar o tipo de conteúdo para o download
$file_extension = strtolower($row['Extensao'] ?? pathinfo($row['CaminhoFicheiro'], PATHINFO_EXTENSION));
$content_types = [
    'pdf' => 'application/pdf',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'csv' => 'text/csv',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'xls' => 'application/vnd.ms-excel',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'txt' => 'text/plain',
    'zip' => 'application/zip'
];
$content_type = $content_types[$file_extension] ?? 'application/octet-stream';

// Forçar download ou exibir no navegador (para imagens e PDFs)
$force_download = isset($_GET['force_download']) && $_GET['force_download'] == '1';
$inline_types = ['pdf', 'jpg', 'jpeg', 'png', 'gif'];

if ($force_download || !in_array($file_extension, $inline_types)) {
    // Forçar download
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($row['CaminhoFicheiro']) . '"');
} else {
    // Exibir no navegador (para imagens e PDFs)
    header('Content-Type: ' . $content_type);
    header('Content-Disposition: inline; filename="' . basename($row['CaminhoFicheiro']) . '"');
}

header('Content-Length: ' . filesize($row['CaminhoFicheiro']));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');

// Limpar buffers de saída
if (ob_get_level()) {
    ob_end_clean();
}

// Enviar o ficheiro
readfile($row['CaminhoFicheiro']);
exit;