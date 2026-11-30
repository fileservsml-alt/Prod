<?php
function obter_resumo_carga($link, $cargaid) {
    $html = "<table class='table table-bordered'>";
    $html .= "<thead class='thead-dark'>";
    $html .= "<tr class='text-center'>";
    $html .= "<th scope='col'>Qtd</th>";
    $html .= "<th scope='col'>Madeira</th>";
    $html .= "<th scope='col'>Travamentos</th>";
    $html .= "<th scope='col'>Total Peças</th>";
    $html .= "<th scope='col'>Total m³</th>";
    $html .= '<th scope="col">Passaportes <input type="submit" class="btn btn-warning" value="Imprimir" onClick="window.open(\'passaportes_carga_report.php?carga=' . $cargaid . '\')"/></th>';
    $html .= "</tr>";
    $html .= "</thead><tbody>";

    $stmt = $link->prepare("SELECT COUNT(MaloteID) AS malotes_num, Partsize, Travsize FROM tblmalotes WHERE Carga = ? AND Estado > 0 GROUP BY Partsize, Travsize ORDER BY Part_length DESC, Part_width, Part_thick, Part_num, Part_qual, malotes_num DESC");
    $stmt->bind_param("i", $cargaid);
    $stmt->execute();
    $result = $stmt->get_result();
    $total_pcs = $total_malotes = $cubic_total = 0;

    while ($row_mal = $result->fetch_assoc()) {
        $malotes_num = $row_mal['malotes_num'];
        $partsize = $row_mal['Partsize'];
        $travsize = $row_mal['Travsize'];

        // Contar malotes
        $stmt_count = $link->prepare("SELECT COUNT(*) as qty FROM tblmalotes WHERE Carga = ? AND Partsize = ? AND Travsize = ? AND Estado > 0");
        $stmt_count->bind_param("iss", $cargaid, $partsize, $travsize);
        $stmt_count->execute();
        $result_count = $stmt_count->get_result();
        $row_count = $result_count->fetch_assoc();
        $qty = $row_count['qty'];

        // Obter peça e travamento para cálculo
        $stmt_calc = $link->prepare("SELECT Part_num, Part_length, Part_width, Part_thick, Trav_num, Trav_length, Trav_width, Trav_thick FROM tblmalotes WHERE Carga = ? AND Partsize = ? AND Travsize = ? AND Estado > 0 LIMIT 1");
        $stmt_calc->bind_param("iss", $cargaid, $partsize, $travsize);
        $stmt_calc->execute();
        $result_calc = $stmt_calc->get_result();
        $row_calc = $result_calc->fetch_assoc();

        $part_num = $row_calc['Part_num'];
        $part_length = $row_calc['Part_length'];
        $part_width = $row_calc['Part_width'];
        $part_thick = $row_calc['Part_thick'];

        $trav_num = $row_calc['Trav_num'];
        $trav_length = $row_calc['Trav_length'];
        $trav_width = $row_calc['Trav_width'];
        $trav_thick = $row_calc['Trav_thick'];

        $part_cubic = $part_num * $part_length * $part_width * $part_thick;
        $trav_cubic = $trav_num == 0 ? 0 : ($trav_num * $trav_length * $trav_width * $trav_thick);

        $line_cubic = $qty * ($part_cubic + $trav_cubic);
        $pcs = $qty * ($part_num + $trav_num);
        $total_pcs += $pcs;
        $total_malotes += $malotes_num;
        $cubic_total += $line_cubic;

        // Obter passaportes agrupados
        $passaportes_array = [];
        $stmt_pass = $link->prepare("
            SELECT passaporte 
            FROM tblmalotes 
            WHERE Carga = ? AND Partsize = ? AND Travsize = ? AND Estado > 0 
            ORDER BY passaporte
        ");
        $stmt_pass->bind_param("iss", $cargaid, $partsize, $travsize);
        $stmt_pass->execute();
        $result_pass = $stmt_pass->get_result();
        while($row_pass = $result_pass->fetch_assoc()) {
            if (!empty($row_pass['passaporte'])) {
                $passaportes_array[] = $row_pass['passaporte'];
            }
        }

        $passaportes_resumo = "";
        if (!empty($passaportes_array)) {
            sort($passaportes_array);
            $grupos = [];
            $inicio = $passaportes_array[0];
            $fim = $inicio;
            $count = 1;

            for ($i = 1; $i < count($passaportes_array); $i++) {
                if ($passaportes_array[$i] == $fim + 1) {
                    $fim = $passaportes_array[$i];
                    $count++;
                } else {
                    $grupos[] = $count == 1 ? "(1)$inicio" : "($count)$inicio-$fim";
                    $inicio = $fim = $passaportes_array[$i];
                    $count = 1;
                }
            }
            $grupos[] = $count == 1 ? "(1)$inicio" : "($count)$inicio-$fim";
            $passaportes_resumo = implode(" ", $grupos);
        }
        
        // Adicionar linha à tabela
        $html .= "<tr>";
        $html .= "<td class='text-center'>{$qty}</td>";
        $html .= "<td class='text-center'>" . htmlspecialchars($partsize) . "</td>";
        $html .= "<td class='text-center'>" . htmlspecialchars($travsize) . "</td>";
        $html .= "<td class='text-center'>{$pcs}</td>";
        $html .= "<td class='text-center'>" . round($line_cubic / 1000000000, 3) . "</td>";
        $html .= "<td class='text-left'>" . htmlspecialchars($passaportes_resumo) . "</td>";
        $html .= "</tr>";
    }
    $html .= "<tr>";
    $html .= "<th class='text-center'>" . $total_malotes . "</td>";
    $html .= "<th colspan='2'></td>";
    $html .= "<th class='text-center'>" . $total_pcs . "</td>";
    $html .= "<th class='text-center'>" . round($cubic_total / 1000000000, 3) . " m³</td>";
    $html .= "</tbody></table>";

    return $html;
}

?>