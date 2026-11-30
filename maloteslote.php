<!DOCTYPE html>
<html lang="pt">
	<head>
		<style>
			body{ font: 14px sans-serif; }
			.wrapper{ width: 500px; padding: 20px; justify-content: center; min-height: 100vh; }
			.form{ width: 50%; }
		</style>
	</head>
<body class="p-3 m-0 border-0 bd-example">
	<?php include "menu.php"; ?>
	<div class="wrapper">
		<form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" >
			<h2>Malotes para o lote</h2>
			<div class="form-group">
				<?php $qry = mysqli_query($link, "SELECT CONCAT(Part_qual,' ',Part_num',' ','Part_length','X','Part_width','X','Part_thick') AS Part_medidas from producao.tblmalotes where Lote = '0'", MYSQLI_USE_RESULT);?>
				<select name="loteMalote" size="25" multiple="multiple">
				<?php while($row = mysqli_fetch_assoc($qry)){?>
				<option value="<?php echo $row['MaloteID'];?>"><?php echo $row['Part_medidas'];?></option>
				<?php }?>
				</select>
			</div>
			<br></br>
			<div class="form-group">
				<input type="submit" class="btn btn-primary" value="Submeter">
			</div>
		</form>
	</div>
</body>
</html>