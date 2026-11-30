<!DOCTYPE html>
<html lang="pt">
<head>

</head>
<body>
<form method="post">
	<div class="p-2 mb-2 bg-body rounded col-lg-5">
		<div class="row">
			<div class="form-group col-lg-3">
				<label><b>Número de Malotes</b></label>
			</div>
			<div class="form-group col-lg-2 p-2">
				<input type="text" name="quantidade" class="form-control" value="<?php echo $quantidade; ?>">
			</div>
			<div class="form-group col p-2">
				<input type="submit" name="addmalotes" class="btn btn-primary" value="Adicionar Malote">
			</div>
		</div>
		<div class="row">
			<div class="card border-secondary text-center shadow mb-2 rounded col">
				<h5>Peças</h5>
				<div class="row">
					<div class="form-group col">
						<label><b>Qualidade</b></label>
					</div>
					<div class="form-group col">
						<label><b>Número</b></label>
					</div>
					<div class="form-group col">
						<label><b>Comprimento</b></label>
					</div>
					<div class="form-group col">
						<label><b>Largura</b></label>
					</div>
					<div class="form-group col">
						<label><b>Espessura</b></label>
					</div>
				</div>
				<div class="row text-center">
					<div class="form-group col p-2">
						<select name="part_qual" class="form-control <?php echo (!empty($part_qual_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $part_qual; ?>">
							<option value="1" selected>1ª</option>
							<option value="2">2ª</option>
						</select>
						<span class="invalid-feedback"><?php echo $part_qual_err; ?></span>
					</div>
					<div class="form-group col p-2">
						<input type="text" name="part_num" class="form-control <?php echo (!empty($part_num_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $part_num; ?>">
						<span class="invalid-feedback"><?php echo $part_num_err; ?></span>
					</div>
					<div class="form-group col p-2">
						<input type="text" name="part_length" class="form-control <?php echo (!empty($part_length_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $part_length; ?>">
						<span class="invalid-feedback"><?php echo $part_length_err; ?></span>
					</div>
					<div class="form-group col p-2">
						<input type="text" name="part_width" class="form-control <?php echo (!empty($part_width_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $part_width; ?>">
						<span class="invalid-feedback"><?php echo $part_width_err; ?></span>
					</div>
					<div class="form-group col p-2">
						<input type="text" name="part_thick" class="form-control <?php echo (!empty($part_thick_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $part_thick; ?>">
						<span class="invalid-feedback"><?php echo $part_thick_err; ?></span>
					</div>
				</div>
			</div>
		</div>
		<div class="row">
			<div class="card border-secondary text-center shadow mb-2 rounded col">
				<h5>Travamentos</h5>
				<div class="row">
					<div class="form-group col">
						<label><b>Qualidade</b></label>
					</div>
					<div class="form-group col">
						<label><b>Número</b></label>
					</div>
					<div class="form-group col">
						<label><b>Comprimento</b></label>
					</div>
					<div class="form-group col">
						<label><b>Largura</b></label>
					</div>
					<div class="form-group col">
						<label><b>Espessura</b></label>
					</div>
				</div>
				<div class="row text-center">
					<div class="form-group col p-2">
						<select name="trav_qual" class="form-control" value="<?php echo $trav_qual; ?>">
							<option value="0" selected></option>
							<option value="1">1ª</option>
							<option value="2">2ª</option>
						</select>
					</div>
					<div class="form-group col p-2">
						<input type="text" name="trav_num" class="form-control" value="<?php echo $trav_num; ?>">
					</div>
					<div class="form-group col p-2">
						<input type="text" name="trav_length" class="form-control" value="<?php echo $trav_length; ?>">
					</div>
					<div class="form-group col p-2">
						<input type="text" name="trav_width" class="form-control" value="<?php echo $trav_width; ?>">
					</div>
					<div class="form-group col p-2">
						<input type="text" name="trav_thick" class="form-control" value="<?php echo $trav_thick; ?>">
					</div>
				</div>
			</div>
		</div>
	</div>
</form>
</body>
</html>