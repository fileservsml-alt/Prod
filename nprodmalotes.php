<?php
// Initialize the session
require_once "config.php";
checkAuth();

$nprodid = $nprod = $cliente = $data = "";
$part_size = "";
$part_num = $part_length = $part_width = $part_thick = "";
$quantidade = "";

$sql_nprodid = "SELECT Max(tblnprod.NprodID) AS MaxNprod FROM tblnprod;";
$sql_result_nprodid = mysqli_query($link, $sql_nprodid);
$row_nprodid = mysqli_fetch_array($sql_result_nprodid,MYSQLI_ASSOC);
$nprodid = $row_nprodid["MaxNprod"];

// Get nprod info

$sql_command = "SELECT * FROM tblnprod WHERE NprodID = '{$nprodid}';";
$sql_result = mysqli_query($link, $sql_command);
$row = mysqli_fetch_array($sql_result,MYSQLI_ASSOC);
$nprod = $row["Nprod"];
$data = $row["Data"];
$clienteid = $row["Cliente"];
$sql_cliente = "SELECT * FROM tblclientes WHERE ClienteID = '{$clienteid}';";
$sql_result_cliente = mysqli_query($link, $sql_cliente);
$row_cliente = mysqli_fetch_array($sql_result_cliente,MYSQLI_ASSOC);
$cliente = $row_cliente["Nome"];
$obs = $row["Obs"];

if(isset($_POST['addmalotes'])) {
	// Validate comprimento
	if(empty(trim($_POST["part_length"]))){
		$part_length_err = "Please enter a comprimento.";
	} else {
		$part_length = trim($_POST["part_length"]);
	}
	// Validate largura
	if(empty(trim($_POST["part_width"]))){
		$part_width_err = "Please enter a largura.";
	} else {
		$part_width = trim($_POST["part_width"]);
	}
	// Validate espessura
	if(empty(trim($_POST["part_thick"]))){
		$part_thick_err = "Please enter a espessura.";
	} else {
		$part_thick = trim($_POST["part_thick"]);
	}
	$quantidade = $_POST["quantidade"];

	if(empty($quantidade)){
		$quantidade = "1";
	}

if($part_length > 0) {
	$part_size = "{$part_length}X{$part_width}X{$part_thick}";
} else {
	$part_size = "";}

	if(empty($part_length_err) && empty($part_width_err) && empty($part_thick_err) && empty($estado_err)){
		$sql = "INSERT INTO tblmalotesnprod (qty, part_num, part_length, part_width, part_thick, nprod, partsize) VALUES ('$quantidade', '$part_num', '$part_length', '$part_width', '$part_thick', '$nprodid', '$part_size')";
		mysqli_query($link, $sql);
	}
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<style>
	body {
		font: 14px;
		font-family: Arial, Helvetica, sans-serif;
	}
	.wrapper {
		width: 1000px;
		padding: 20px;
		justify-content: center;
		min-height: 100vh;
	}
	.form {
		width: 100%;
	}
	* {
		box-sizing: border-box;
	}
	/* Float three columns side by side */
	.column {
		float: left;
		width: 33%;
		padding: 0 - 20px;
	}
	/* Remove extra left and right margins, due to padding */
	.row {
		margin: 0 - 10px;
	}
	/* Clear floats after the columns */
	.row:after {
		content: "";
		display: table;
		clear: both;
	}
	/* Responsive columns */
	@media screen and (max-width: 1000px) {
		.column {
			width: 50%;
			display: block;
			margin-bottom: 20px;
		}
	}
	/* Style the counter cards */
	.card {
		box-shadow: 0 4px 8px 0 rgba(0, 0, 0, 0.2);
		padding: 16px;
		text-align: center;
		background-color: #f1f1f1;
	}
	.result p{
		margin: 0;
		padding: 7px 10px;
		border: 1px solid #CCCCCC;
		border-top: none;
		cursor: pointer;
	}
	.result p:hover{
		background: #f2f2f2;
	}
	tr:nth-child(even) {
		background-color: #D6EEEE;
	}
	th, td {
		padding-top: 5px;
		padding-bottom: 5px;
		padding-left: 20px;
		padding-right: 20px;
	}
	th {
		background-color: #D6EEEE;
		text-align: center;
		font: 16px sans-serif;
	}
	
	table, th, td {
		border: 1px solid black;
	}
</style>
<script>
$(document).ready(function(){
    $('.searchcliente input[type="text"]').on("keyup input", function(){
        /* Get input value on change */
        var inputVal = $(this).val();
        var resultDropdown = $(this).siblings(".result");
        if(inputVal.length){
            $.get("searchcliente.php", {term: inputVal}).done(function(data){
                // Display the returned data in browser
                resultDropdown.html(data);
            });
        } else{
            resultDropdown.empty();
        }
    });
    
    // Set search input value on click of result item
    $(document).on("click", ".result p", function(){
        $(this).parents(".searchcliente").find('input[type="text"]').val($(this).text());
        $(this).parent(".result").empty();
    });
});
</script>
</head>
<body class="p-3 m-0 border-0 bd-example">
	<?php include "menu.php"; ?>
	<div class="wrapper">
		<form method="post">
			<h2>Criar Nota de Produção</h2>
				<div class="row">
					<div class="column">
						<div class="form-group">
							<label><b>Nota de Produção</b></label>
							<div class="form-group">
								<input type="text" name="nprod" class="form-control <?php echo (!empty($nprod_err)) ? 'is-invalid' : ''; ?>" placeholder="<?php echo $nprod; ?>" />
							</div>
						</div>
					</div>
					<div class="column">
						<div class="form-group">
							<label><b>Data</b></label>
							<div class="form-group">
								<input type="text" name="data" class="form-control <?php echo (!empty($nprod_err)) ? 'is-invalid' : ''; ?>" placeholder="<?php echo $data; ?>" />
							</div>
						</div>
					</div>
				</div>
				<div class="ruw">
					<div class="form-group">
						<label><b>Cliente</b></label>
						<div class="searchcliente">
							<input type="text" name="cliente" class="form-control <?php echo (!empty($nprod_err)) ? 'is-invalid' : ''; ?>" placeholder="<?php echo $cliente; ?>" />
						</div>
					</div>
				</div>
				<div class="row">
					<div class="column">
						<div class="form-group">
							<br>
							<input type="submit" name="addmalotes" class="btn btn-primary" value="Adicionar Malotes">
						</div>
					</div>
				</div>
			<div class="row">
				<div class="column">
					<div class="card">
						<div class="form-group">
							<label>Comprimento</label>
							<input type="text" name="part_length" class="form-control <?php echo (!empty($part_length_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $part_length; ?>">
							<span class="invalid-feedback"><?php echo $part_length_err; ?></span>
						</div>
						<div class="form-group">
							<label>Largura</label>
							<input type="text" name="part_width" class="form-control <?php echo (!empty($part_width_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $part_width; ?>">
							<span class="invalid-feedback"><?php echo $part_width_err; ?></span>
						</div>
						<div class="form-group">
							<label>Espessura</label>
							<input type="text" name="part_thick" class="form-control <?php echo (!empty($part_thick_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $part_thick; ?>">
							<span class="invalid-feedback"><?php echo $part_thick_err; ?></span>
						</div>
					</div>
				</div>
			</div>
			<table>
				<th><b>Quant.</th>
				<th><b>Madeira</th>
				<tbody><?php
					$sql_nprodid = "SELECT Max(tblnprod.NprodID) AS MaxNprod FROM tblnprod;";
					$sql_result_nprodid = mysqli_query($link, $sql_nprodid);
					$row_nprodid = mysqli_fetch_array($sql_result_nprodid,MYSQLI_ASSOC);
					$nprodid = $row_nprodid["MaxNprod"];
					$result = mysqli_query($link, "SELECT * FROM tblmalotesnprod WHERE Nprod = ${nprodid}");
					if ($result->num_rows > 0) {
						// output data of each row
						while($row = $result->fetch_assoc()) {
					?>
					<tr>
						<td><?php if ($row["Qty"] != 1) echo $row["Qty"]?></td>
						<td><?php if ($row["Part_num"] == 0){
									echo $row["Part_length"]. "X" . $row["Part_width"]. "X" . $row["Part_thick"];
								} else {
									echo $row["Part_num"]. " " . $row["Part_length"]. "X" . $row["Part_width"]. "X" . $row["Part_thick"];
								}?>
					</tr>
					<?php
						}
						}
					?>
				</tbody>
			</table>
		</form>
	</div>
</body>
</html>