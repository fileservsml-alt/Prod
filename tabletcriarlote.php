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

$sql_command = "SELECT Max(tbllotes.Lote) AS MaxOfLote FROM tbllotes;";
$sql_result = mysqli_query($link, $sql_command);
$row = mysqli_fetch_array($sql_result,MYSQLI_ASSOC);
$maxoflote = $row["MaxOfLote"];
$lote = $maxoflote + 1;

$estufa = "";
$data_err = $lote_err = $estufa_err = "";

if($_SERVER["REQUEST_METHOD"] == "POST"){

	// Validate estufa
	if(empty(trim($_POST["estufa"]))){
		$estufa_err = "Please enter a estufa.";     
	} else {
		$estufa = trim($_POST["estufa"]);
	}
	// Validate data
	if(empty(trim($_POST["data"]))){
		$data_err = "Please enter a data.";     
	} else {
		$data = trim($_POST["data"]);
	}

	if(empty($lote_err) && empty($estufa_err) && empty($data_err)){
		$username = $_SESSION['username'] ?? 'Unknown User';
        $currentTime = date('Y-m-d H:i:s');
		$estado = 1;

		// Prepare an insert statement
		$sql = "INSERT INTO tbllotes (Lote, Estufa, Data, Estado, created_by, created_at) VALUES (?,?,?,?,?,?)";

		if($stmt = mysqli_prepare($link, $sql)){
			// Bind variables to the prepared statement as parameters
			mysqli_stmt_bind_param($stmt, "iisiss", $lote, $estufa, $data, $estado, $username, $currentTime);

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

	$sql_lote = "SELECT * FROM tbllotes WHERE LoteID = (SELECT MAX(LoteID) FROM tbllotes);";
	$stmt_lote = mysqli_prepare($link, $sql_lote);
    mysqli_stmt_execute($stmt_lote);
    $result_lote = mysqli_stmt_get_result($stmt_lote);
    $row_lote = mysqli_fetch_array($result_lote, MYSQLI_ASSOC);
	$maxofloteid = $row_lote['LoteID'];
	// Close connection
	mysqli_close($link);
	header("location: tableteditarlote.php?loteid=$maxofloteid");
}
?>

<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <?php include 'tabletheader.php'; ?>
    <title>Criar lote</title>
</head>
<body>
    <?php include 'tabletmenu.php'; ?>

    <h1 class="titulo-pagina">Criar lote <small>Novo tratamento HT</small></h1>

    <div class="container" style="max-width: 34rem; padding: 0.7rem 1rem;">
        <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" class="bg-white p-3 rounded-3 shadow-sm d-flex flex-column gap-3">
            <div>
                <label class="form-label"><b>Lote</b></label>
                <input type="text" name="lote" class="form-control <?php echo (!empty($lote_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $lote; ?>" readonly>
                <span class="invalid-feedback"><?php echo $lote_err; ?></span>
            </div>
            <div>
                <label class="form-label"><b>Estufa</b></label>
                <select name="estufa" class="form-select <?php echo (!empty($estufa_err)) ? 'is-invalid' : ''; ?>" required>
                    <option value="" selected>Escolhe a estufa</option>
                    <option value="1">Estufa 1</option>
                    <option value="2">Estufa 2</option>
                    <option value="3">Estufa 3</option>
                </select>
                <span class="invalid-feedback"><?php echo $estufa_err; ?></span>
            </div>
            <div>
                <label class="form-label"><b>Data</b></label>
                <input type="date" name="data" class="form-control <?php echo (!empty($data_err)) ? 'is-invalid' : ''; ?>" value="<?php echo date('Y-m-d'); ?>" required>
                <span class="invalid-feedback"><?php echo $data_err; ?></span>
            </div>
            <button type="submit" class="btn btn-primary btn-lg w-100">Criar lote</button>
        </form>
    </div>
</body>
</html>
