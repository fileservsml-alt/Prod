<?php
require_once "config.php";
checkAuth();

function fetchCargasComCliente($link) {
    $sql = "SELECT c.*, cl.Abreviado, cl.Nome
            FROM tblcargas c
            LEFT JOIN tblclientes cl ON cl.ClienteID = c.Cliente
            WHERE c.Estado = 7
            ORDER BY c.Carga ASC";
    $stmt = $link->prepare($sql);
    $stmt->execute();
    return $stmt->get_result();
}

function fetchMalotesPorCargas($link, array $cargaIds) {
    if (empty($cargaIds)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($cargaIds), '?'));
    $types = str_repeat('i', count($cargaIds));

    $sql = "SELECT DISTINCT Carga, Mal_Partsize
            FROM tblmalotes
            WHERE Carga IN ($placeholders)
            ORDER BY MaloteID ASC";

    $stmt = $link->prepare($sql);
    $stmt->bind_param($types, ...$cargaIds);
    $stmt->execute();
    $result = $stmt->get_result();

    $malotesPorCarga = [];
    while ($row = $result->fetch_assoc()) {
        $malotesPorCarga[$row['Carga']][] = $row['Mal_Partsize'];
    }

    return $malotesPorCarga;
}
?>

<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <?php include 'tabletheader.php'; ?>
    <title>Cargas prontas</title>
</head>
<body>
    <?php include 'tabletmenu.php'; ?>

    <?php
    $cargasResult = fetchCargasComCliente($link);
    $cargas = $cargasResult->fetch_all(MYSQLI_ASSOC);
    ?>
    <h1 class="titulo-pagina">
        Cargas prontas
        <small>Toque numa carga para a carregar</small>
    </h1>

    <div class="lista-cargas">
        <?php
        if (count($cargas) > 0) {
            $cargaIds = array_column($cargas, 'CargasID');
            $malotesPorCarga = fetchMalotesPorCargas($link, $cargaIds);

            foreach ($cargas as $row) {
                $nomeCliente = !empty($row['Abreviado'])
                    ? $row['Abreviado']
                    : ucfirst($row['Nome'] ?? 'Cliente desconhecido');

                $malotes = $malotesPorCarga[$row['CargasID']] ?? [];
                ?>
                <a class="btn-carga" href="tabletloadcarga.php?carga=<?php echo urlencode($row['CargasID']); ?>" role="button">
                    <strong><?php echo htmlspecialchars($row['Carga']); ?></strong> -
                    <?php echo htmlspecialchars($nomeCliente, ENT_QUOTES, 'UTF-8'); ?>
                    <span class="btn-carga-medidas"><?php echo htmlspecialchars(implode(' - ', $malotes)); ?></span>
                </a>
                <?php
            }
        } else {
            ?>
            <div class="alert alert-info" role="alert" style="grid-column: 1 / -1;">
                <i class="bi bi-info-circle"></i> Não há cargas prontas neste momento.
            </div>
            <?php
        }
        ?>
    </div>
</body>
</html>
