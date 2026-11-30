<?php
require_once "config.php";
checkAuth();

// Verifica se há registros selecionados
if ($_SERVER["REQUEST_METHOD"] == "POST" && !empty($_POST['ids'])) {
    $ids = explode(",", $_POST['ids']);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $query = "SELECT * FROM tblmalotes WHERE MaloteID IN ($placeholders)";
    $stmt = $link->prepare($query);
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $result = $stmt->get_result();
    $dados = $result->fetch_all(MYSQLI_ASSOC);

} else {
    die("Nenhum item selecionado.");
}

// Opções de dropdown para Estado, Part_qual e Trav_qual
$estadoOptions = [
    0 => "Anulado",
    3 => "Produzido",
    4 => "Tratamento HT",
    5 => "Em Arrefecimento",
    6 => "Tratamento FKR",
    7 => "Pronto a Carregar",
    8 => "Faturado",
    9 => "Pago"
];
$qualidadeOptions = [0 => "", 1 => "1ª", 2 => "2ª"];
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <script>
        function atualizarCampos(id) {
            let partNum = document.getElementById('part_num_' + id).value;
            let partLength = document.getElementById('part_length_' + id).value;
            let partWidth = document.getElementById('part_width_' + id).value;
            let partThick = document.getElementById('part_thick_' + id).value;
            let partQual = document.getElementById('part_qual_' + id).value;

            let travNum = document.getElementById('trav_num_' + id).value;
            let travLength = document.getElementById('trav_length_' + id).value;
            let travWidth = document.getElementById('trav_width_' + id).value;
            let travThick = document.getElementById('trav_thick_' + id).value;
            let travQual = document.getElementById('trav_qual_' + id).value;

            document.getElementById('partsize_' + id).value = `${partNum}p ${partLength}X${partWidth}X${partThick} ${partQual}ª`;
            document.getElementById('mal_partsize_' + id).value = `${partLength}X${partWidth}X${partThick} ${partQual}ª`;
            document.getElementById('travsize_' + id).value = `${travNum}p ${travLength}X${travWidth}X${travThick} ${travQual}ª`;
            document.getElementById('mal_travsize_' + id).value = `${travLength}X${travWidth}X${travThick} ${travQual}ª`;
        }
    </script>
</head>
<body>
    <?php include 'menu.php'; ?>
    <div class="container">
        <h1 class="mb-4">Editar Malotes</h1>

        <form action="salvar_edicao.php" method="POST">
            <table class="table table-bordered table-sm text-center">
                <thead class="table-primary">
                    <tr>
						<th colspan="5">Madeira</th>
						<th colspan="5">Travamentos</th>
						<th rowspan="2" class="col-1">Estado</th>
                        <th rowspan="2" class="col-5">Obs</th>
					</tr>
					<tr>
						<th>Qual.</th>
                        <th>Num.</th>
                        <th>Comp.</th>
                        <th>Larg.</th>
                        <th>Esp.</th>
                        <th>Qual.</th>
                        <th>Num.</th>
                        <th>Comp.</th>
                        <th>Larg.</th>
                        <th>Esp.</th>
                    </tr>
                </thead>
                <tbody class="table-striped">
                    <?php foreach ($dados as $row): ?>
						<input type="hidden" name="ids[]" value="<?= $row['MaloteID'] ?>">
                        <tr>
							<!-- Campos Part -->
							<td>
								<select class="form-control" id="part_qual_<?= $row['MaloteID'] ?>" name="Part_qual[<?= $row['MaloteID'] ?>]" onchange="atualizarCampos(<?= $row['MaloteID'] ?>)">
									<?php foreach ($qualidadeOptions as $key => $label): ?>
										<option value="<?= $key ?>" <?= ($row['Part_qual'] == $key) ? 'selected' : '' ?>><?= $label ?></option>
									<?php endforeach; ?>
								</select>
							</td>

							<?php foreach (['Part_num', 'Part_length', 'Part_width', 'Part_thick'] as $campo): ?>
								<td><input type="text" class="form-control" id="<?= $campo . '_' . $row['MaloteID'] ?>" name="<?= $campo . '[' . $row['MaloteID'] . ']' ?>" value="<?= htmlspecialchars($row[$campo] ?? '') ?>" oninput="atualizarCampos(<?= $row['MaloteID'] ?>)"></td>
							<?php endforeach; ?>

							<!-- Campos Trav -->
							<td>
								<select class="form-control" id="trav_qual_<?= $row['MaloteID'] ?>" name="Trav_qual[<?= $row['MaloteID'] ?>]" onchange="atualizarCampos(<?= $row['MaloteID'] ?>)">
									<?php foreach ($qualidadeOptions as $key => $label): ?>
										<option value="<?= $key ?>" <?= ($row['Trav_qual'] == $key) ? 'selected' : '' ?>><?= $label ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							
							<?php foreach (['Trav_num', 'Trav_length', 'Trav_width', 'Trav_thick'] as $campo): ?>
								<td><input type="text" class="form-control" id="<?= $campo . '_' . $row['MaloteID'] ?>" name="<?= $campo . '[' . $row['MaloteID'] . ']' ?>" value="<?= ($row[$campo] ?? '') == 0 ? '' : htmlspecialchars($row[$campo] ?? '') ?>" oninput="atualizarCampos(<?= $row['MaloteID'] ?>)"></td>
							<?php endforeach; ?>
							
							<td>
								<select class="form-control" name="Estado[<?= $row['MaloteID'] ?>]">
									<?php foreach ($estadoOptions as $key => $label): ?>
										<option value="<?= $key ?>" <?= (intval($row['Estado']) === $key) ? 'selected' : '' ?>><?= $label ?></option>
									<?php endforeach; ?>
								</select>
							</td>

							<td><input type="text" class="form-control" name="Obs[<?= $row['MaloteID'] ?>]" value="<?= htmlspecialchars($row['Obs'] ?? '') ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <button type="submit" class="btn btn-success">Salvar Alterações</button>
            <a href="editarmalote.php" class="btn btn-secondary">Cancelar</a>
        </form>
    </div>
</body>
</html>
