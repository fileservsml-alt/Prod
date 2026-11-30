<?php
// Sanitize the `cliente` parameter from GET
if (isset($_GET['cliente']) && isset($_GET['carga'])) {
    $clienteid = intval($_GET['cliente']); // Ensure it's an integer
    $cargaid = intval($_GET['carga']);
}

$showZeroStock = isset($_GET['show_zero_stock']) && $_GET['show_zero_stock'] == '1';

// Function to fetch Cargas data
function fetchCargasData($link, $clienteid) {
    $sql = "SELECT CargasID FROM tblcargas WHERE Cliente = ?";
    $stmt = mysqli_prepare($link, $sql);
    if (!$stmt) {
        die("Error preparing statement: " . mysqli_error($link));
    }
    mysqli_stmt_bind_param($stmt, "i", $clienteid);
    mysqli_stmt_execute($stmt);
    return mysqli_stmt_get_result($stmt);
}

// Function to fetch Cargas Medidas data
function fetchCargasMedidas($link, $cargaid) {
    $sql = "SELECT DISTINCT Mal_Partsize, Mal_Travsize FROM tblmalotes WHERE Carga = ?";
    $stmt = mysqli_prepare($link, $sql);
    if (!$stmt) {
        die("Error preparing statement: " . mysqli_error($link));
    }
    mysqli_stmt_bind_param($stmt, "i", $cargaid);
    mysqli_stmt_execute($stmt);
    return mysqli_stmt_get_result($stmt);
}

// Function to fetch stock value
function fetchStockValue($link, $partsize, $travsize) {
    $sql = "SELECT COUNT(Mal_Partsize) AS StockTotal FROM tblmalotes WHERE Mal_Partsize = ? AND Mal_Travsize = ? AND Carga IS NULL AND Estado != 0";
    $stmt = mysqli_prepare($link, $sql);
    if (!$stmt) {
        die("Error preparing statement: " . mysqli_error($link));
    }
    mysqli_stmt_bind_param($stmt, "ss", $partsize, $travsize);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    return $row['StockTotal'] ?? null; // Return null if no result
}
?>
<table class="table table-sm table-striped text-center">
    <thead>
        <tr>
            <th colspan="3">
                <div class="d-flex align-items-center justify-content-center">
                    <h6 class="mb-0 me-2">Madeira Sem Cliente</h6>
                    <div class="form-check form-switch d-inline-block">
                        <input class="form-check-input" type="checkbox" id="showZeroStock" 
                            <?= $showZeroStock ? 'checked' : '' ?>
                            onchange="toggleZeroStock(this)">
                        <label class="form-check-label" for="showZeroStock">
                            Mostrar stock zero
                        </label>
                    </div>
                </div>
            </th>
        </tr>
    </thead>
</table>

<div class="scrollable-table">
    <table class="table table-sm table-striped text-center mb-0">
        <thead>
            <tr>
                <th>Stock</th>
                <th>Madeira</th>
                <th>Travamentos</th>
            </tr>
        </thead>
        <tbody>
        <?php
        if (isset($clienteid)) {
            $cargas = fetchCargasData($link, $clienteid);
            $uniqueMeasures = [];
            
            while ($row_cargas = mysqli_fetch_assoc($cargas)) {
                $cargaid = $row_cargas['CargasID'];
                $malotes = fetchCargasMedidas($link, $cargaid);
                
                while ($row_malotes = mysqli_fetch_assoc($malotes)) {
                    $key = $row_malotes["Mal_Partsize"] . '|' . $row_malotes["Mal_Travsize"];
                    if (!isset($uniqueMeasures[$key])) {
                        $uniqueMeasures[$key] = [
                            'Mal_Partsize' => $row_malotes["Mal_Partsize"],
                            'Mal_Travsize' => $row_malotes["Mal_Travsize"]
                        ];
                    }
                }
            }
            
            foreach ($uniqueMeasures as $measure) {
                $stockValue = fetchStockValue($link, $measure["Mal_Partsize"], $measure["Mal_Travsize"]);
                // Mostra todas as linhas se showZeroStock estiver ativo, ou apenas as com stock > 0
                if ($showZeroStock || $stockValue != 0) { ?>
                    <tr>
                        <td><?= $stockValue !== null ? htmlspecialchars($stockValue) : "0" ?></td>
                        <td><?= htmlspecialchars($measure["Mal_Partsize"]) ?></td>
                        <td><?= $measure["Mal_Travsize"] > 0 ? htmlspecialchars($measure["Mal_Travsize"]) : "" ?></td>
                    </tr>
                <?php }
            }
        }
        ?>
        </tbody>
    </table>
</div>

<script>
function toggleZeroStock(checkbox) {
    const url = new URL(window.location.href);
    if (checkbox.checked) {
        url.searchParams.set('show_zero_stock', '1');
    } else {
        url.searchParams.delete('show_zero_stock');
    }
    window.location.href = url.toString();
}
</script>