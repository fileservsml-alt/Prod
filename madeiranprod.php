<?php
require_once "config.php";
checkAuth();

$cargaid = isset($_GET['carga']) ? intval($_GET['carga']) : 0;

if ($cargaid <= 0) {
    die("<tr><td colspan='3'>ID da carga inválido.</td></tr>");
}

// Função para obter dados completos dos malotes
function getCompleteMalotesData($link, $nprodid) {
    $sql = "SELECT Qty, Partsize, Travsize 
            FROM tblmalotesnprod 
            WHERE Nprod = ? AND Estado > 0";
    
    $stmt = mysqli_prepare($link, $sql);
    if (!$stmt) {
        error_log("Erro SQL: " . mysqli_error($link));
        return false;
    }
    
    mysqli_stmt_bind_param($stmt, 'i', $nprodid);
    if (!mysqli_stmt_execute($stmt)) {
        error_log("Erro ao executar: " . mysqli_stmt_error($stmt));
        return false;
    }
    
    return mysqli_stmt_get_result($stmt);
}

// Obter NprodID da carga
$nprodid = null;
$sql = "SELECT Nprod FROM tblcargas WHERE CargasID = ?";
$stmt = mysqli_prepare($link, $sql);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $cargaid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($row = mysqli_fetch_assoc($result)) {
        $nprodid = $row['Nprod'];
    }
}

// Obter número da Nprod
$nprod = null;
if ($nprodid) {
    $sql = "SELECT Nprod FROM tblnprod WHERE NprodID = ?";
    $stmt = mysqli_prepare($link, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $nprodid);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if ($row = mysqli_fetch_assoc($result)) {
            $nprod = $row['Nprod'];
        }
    }
}
?>

<table class="table table-sm table-striped text-center">
    <thead>
        <tr>
            <th colspan="3">
                <h6>Madeira na Nota de Produção 
                    <a href="editarnprod.php?nprod=<?= htmlspecialchars($nprodid ?? '') ?>">
                        <?= htmlspecialchars($nprod ?? 'N/A') ?>
                    </a>
                </h6>
            </th>
        </tr>
    </thead>
</table>

<div class="scrollable-table">
    <table class="table table-sm table-striped text-center mb-0">
        <thead>
            <tr>
                <th>Qtd.</th>
                <th>Madeira</th>
                <th>Travamentos</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($nprodid): ?>
                <?php
                $result = getCompleteMalotesData($link, $nprodid);
                if ($result && mysqli_num_rows($result) > 0): ?>
                    <?php while ($row = mysqli_fetch_assoc($result)): ?>
                        <tr>
                            <td><?= htmlspecialchars($row['Qty']) ?></td>
                            <td><?= htmlspecialchars($row['Partsize']) ?></td>
                            <td><?= ($row['Travsize'] > 0) ? htmlspecialchars($row['Travsize']) : '' ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan='3'>Nenhuma madeira encontrada</td></tr>
                <?php endif; ?>
            <?php else: ?>
                <tr><td colspan='3'>Carga não encontrada</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>