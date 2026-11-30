<?php
require_once "config.php";
checkAuth();

if (empty($_GET['nprod'])) {
    echo "<tr><td colspan='15'>Nota de Produção não especificada.</td></tr>";
    exit;
}

$nprodid = intval($_GET['nprod']);
$cubico_total = 0;
$peso_total_global = 0;

$sql = "SELECT * FROM tblmalotesnprod WHERE Nprod = ? AND Estado = ?";
$stmt = $link->prepare($sql);
$estado = 1;
$stmt->bind_param("ii", $nprodid, $estado);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo "<tr><td colspan='15'>Nenhum registro encontrado.</td></tr>";
} else {
    $fields = [
        'quantidade' => 'Qty',
        'segunda' => 'segunda',
        'maxsegunda' => 'maxsegunda',
        'part_num' => 'Part_num',
        'part_length' => 'Part_length',
        'part_width' => 'Part_width',
        'part_thick' => 'Part_thick',
        'trav_qual' => 'Trav_qual',
        'trav_num' => 'Trav_num',
        'trav_length' => 'Trav_length',
        'trav_width' => 'Trav_width',
        'trav_thick' => 'Trav_thick',
        'peso' => 'peso'
    ];

    while ($row = $result->fetch_assoc()) {
        $quantidade = ($row['Qty'] == 0) ? 1 : $row['Qty'];
        $peso = $row['peso'] ?? 0;
        
        $part_cubic = $row['Part_num'] * $row['Part_length'] * $row['Part_width'] * $row['Part_thick'];
        $trav_cubic = ($row['Trav_num'] == 0) ? 0 : $row['Trav_num'] * $row['Trav_length'] * $row['Trav_width'] * $row['Trav_thick'];
        
        $cubico = $quantidade * ($row['Part_num'] * $row['Part_length'] * $row['Part_width'] * $row['Part_thick'] + 
                $row['Trav_num'] * $row['Trav_length'] * $row['Trav_width'] * $row['Trav_thick']);

        $cubico_total += $cubico;
        $peso_total = $quantidade * $peso;
        $peso_total_global += $peso_total;

        echo "<tr id='malote_{$row['MaloteID']}' tbl_maloteid='{$row['MaloteID']}'>";
        
        foreach ($fields as $class => $column) {
            $value = htmlspecialchars($row[$column] ?? '');
            
            if ($class == 'trav_qual') {
                echo "<td>
                        <span class='editValue tbl_{$class}'>{$value}</span>
                        <select class='form-control editInput tbl_{$class}' name='{$class}' style='display:none;'>
                            <option value='0'" . ($value == 0 ? ' selected' : '') . "></option>
                            <option value='1'" . ($value == 1 ? ' selected' : '') . ">1ª</option>
                            <option value='2'" . ($value == 2 ? ' selected' : '') . ">2ª</option>
                        </select>
                      </td>";
            } elseif ($class == 'segunda') {
                echo "<td>
                        <span class='editValue tbl_{$class}'>{$value}</span>
                        <select class='form-control editInput tbl_{$class}' name='{$class}' style='display:none;'>
                            <option value='0'" . ($value == 0 ? ' selected' : '') . ">Não</option>
                            <option value='1'" . ($value == 1 ? ' selected' : '') . ">Sim</option>
                        </select>
                    </td>";
            } else {
                echo "<td>
                        <span class='editValue tbl_{$class}'>{$value}</span>
                        <input type='text' class='form-control editInput tbl_{$class}' name='{$class}' value='{$value}' style='display:none;'>
                      </td>";
            }
        }

        echo "<td>
                <span class='editValue tbl_cubico'>" . round($cubico/1000000000, 3) . "</span>
                <span class='editInput tbl_cubico' style='display:none;'>" . round($cubico/1000000000, 3) . "</span>
            </td>";
        echo "<td>  
                <button class='btn btn-primary editbutton'>
                    <span class='glyphicon glyphicon-edit'></span> Editar
                </button>
                <button class='btn btn-success savebutton' style='display:none;'>
                    <span class='glyphicon glyphicon-floppy-disk'></span> Guardar
                </button>
                <button class='btn btn-danger deletebutton' style='display:none;'>
                    <span class='glyphicon glyphicon-trash'></span> Delete
                </button>
              </td>";
        echo "</tr>";
    }
    
    echo "<script>updateTotals();</script>";
}

$stmt->close();
$link->close();
?>