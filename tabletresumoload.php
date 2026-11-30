<?php
function obter_resumo_carga($link, $cargaid) {

    // Obter detalhes dos malotes
    $stmt_mal = $link->prepare("
        SELECT 
            COUNT(MaloteID) AS malotes_num, Partsize, Travsize
        FROM tblmalotes 
        WHERE Carga = ? AND Estado > 0 
        GROUP BY Partsize, Travsize
    ");
    $stmt_mal->bind_param("i", $cargaid);
    $stmt_mal->execute();
    $result_mal = $stmt_mal->get_result();

    // Iniciar o conteúdo HTML
    ob_start();
    ?>
    <div class="table-responsive">
        <table class="table table-striped table-hover">
            <thead>
                <tr class="text-center">
                    <th scope="col">Qtd.</th>
                    <th scope="col">Madeira</th>
                    <th scope="col">Travamentos</th>
                    <th scope="col">Passaportes</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $total_malotes = 0;

                while ($row_mal = $result_mal->fetch_assoc()) {
                    $malotes_num = $row_mal['malotes_num'];
                    $partsize = $row_mal['Partsize'];
                    $travsize = $row_mal['Travsize'];

                    // Obter passaportes associados a esta combinação de Partsize e Travsize
                    $stmt_pass = $link->prepare("
                        SELECT Passaporte
                        FROM tblmalotes
                        WHERE Carga = ? AND Estado > 0 
                        AND Partsize = ? AND Travsize = ?
                        ORDER BY Passaporte ASC
                    ");
                    $stmt_pass->bind_param("iss", $cargaid, $partsize, $travsize);
                    $stmt_pass->execute();
                    $result_pass = $stmt_pass->get_result();

                    // Processar os números dos passaportes sequenciais
                    $passaportes = [];
                    while ($row_pass = $result_pass->fetch_assoc()) {
                        if ($row_pass['Passaporte'] != 0){
                            $passaportes[] = $row_pass['Passaporte'];
                        }
                    }

                    // Agrupar passaportes sequenciais
                    $pcs = agrupar_passaportes($passaportes);

                    // Somar ao total
                    $total_malotes += $malotes_num;

                    echo "<tr>";
                    echo "<td class='text-center'>" . $malotes_num . "</td>";
                    echo "<td class='text-center'>" . htmlspecialchars($partsize) . "</td>";
                    echo "<td class='text-center'>" . htmlspecialchars($travsize) . "</td>";
                    echo "<td class='text-center'>" . htmlspecialchars($pcs) . "</td>";
                    echo "</tr>";
                }
                ?>
                <tr>
                    <th class='text-center'><?= $total_malotes ?></th>
                </tr>
            </tbody>
        </table>
    </div>
    <?php
    return ob_get_clean();
}

// Função para agrupar os passaportes sequenciais
function agrupar_passaportes($passaportes) {
    if (empty($passaportes)) {
        return "Sem Passaporte";
    }

    $grupos = [];
    $inicio = $passaportes[0];
    $contador = 1;

    for ($i = 1; $i < count($passaportes); $i++) {
        if ($passaportes[$i] == $passaportes[$i - 1] + 1) {
            $contador++;
        } else {
            $grupos[] = ($contador > 1) ? "$inicio-" . $passaportes[$i - 1] . "($contador)" : $inicio;
            $inicio = $passaportes[$i];
            $contador = 1;
        }
    }
    $grupos[] = ($contador > 1) ? "$inicio-" . $passaportes[count($passaportes) - 1] . "($contador)" : $inicio;

    return implode(" ", $grupos);
}
?>
