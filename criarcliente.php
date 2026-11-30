<?php
// Initialize the session
require_once "config.php";
checkAuth();
require_once __DIR__ . '/config.php';

// Check if the user is logged in, if not then redirect him to login page
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
	header("location: index.php");
	exit;
	}

	$codigo = $nome = "";
	$codigo_err = $nome_err = "";

if($_SERVER["REQUEST_METHOD"] == "POST"){

	// Validate codigo
	if(empty(trim($_POST["codigo"]))){
		$codigo_err = "Please enter a codigo.";     
	} else {
		$codigo = trim($_POST["codigo"]);
	}
	// Validate nome
	if(empty(trim($_POST["nome"]))){
		$nome_err = "Please enter a nome.";     
	} else {
		$nome = trim($_POST["nome"]);
	}

	if(empty($codigo_err) && empty($nome_err)){
		$username = $_SESSION['username'] ?? 'Unknown User';
        $currentTime = date('Y-m-d H:i:s');

		// Prepare an insert statement
		$sql = "INSERT INTO tblclientes (Codigo, Nome, Estado, created_by, created_at) VALUES (?,?,1,?,?)";

		if($stmt = mysqli_prepare($link, $sql)){
			// Bind variables to the prepared statement as parameters
			mysqli_stmt_bind_param($stmt, "ssss", $codigo, $nome, $username, $currentTime);

			// Attempt to execute the prepared statement
			if(mysqli_stmt_execute($stmt)){
				// Redirect to login page
				header("location: mainmenu.php");
			} else{
				echo "Oops! Something went wrong. Please try again later.";
			}

			// Close statement
			mysqli_stmt_close($stmt);
		}
	}

	// Close connection
	mysqli_close($link);
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
	<?php include 'header.php'; ?>
</head>
<body>
	<?php include "menu.php"; ?>
	<div class="container">
		<form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" >
			<h2>Criar Cliente</h2>
			<div class="form-group">
				<label><b>Código</b></label>
				<input type="text" name="codigo" class="form-control <?php echo (!empty($codigo_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $codigo; ?>">
				<span class="invalid-feedback"><?php echo $codigo_err; ?></span>
			</div>
			<div class="form-group">
				<label><b>Nome</b></label>
				<input type="text" name="nome" class="form-control <?php echo (!empty($nome_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $nome; ?>">
				<span class="invalid-feedback"><?php echo $nome_err; ?></span>
			</div>
			<br></br>
			<div class="form-group">
				<input type="submit" class="btn btn-primary" value="Submeter">
			</div>
		</form>
	</div>
</body>
</html>