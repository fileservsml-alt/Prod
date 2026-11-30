<?php
// Inicializar a sessão
require_once "config.php";
checkAuth();

$clienteid = 0;
$codigo = $cliente = $abreviado = "";
$codigo_err = $cliente_err = $descarga_err = "";

// Verifica se foi passado o parâmetro 'cliente' via GET para editar um cliente
if (isset($_GET['cliente'])) {
    $clienteid = $_GET['cliente'];
    // Usar consulta preparada para prevenir SQL Injection
    $sql_cmd = "SELECT * FROM tblclientes WHERE ClienteID = ?";
    $stmt = mysqli_prepare($link, $sql_cmd);
    mysqli_stmt_bind_param($stmt, 'i', $clienteid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row_edt = mysqli_fetch_array($result, MYSQLI_ASSOC);
    if ($row_edt) {
        $codigo = $row_edt["Codigo"];
        $cliente = $row_edt["Nome"];
        $abreviado = $row_edt["Abreviado"];
    }
}

if (isset($_POST['searchbutton'])) {  // Processa a busca do cliente
    $cliente = trim($_POST["cliente"]);
	$sql_command = "SELECT * FROM tblclientes WHERE Nome = ?";
	$stmt_command = mysqli_prepare($link, $sql_command);
	mysqli_stmt_bind_param($stmt_command, 's', $cliente);
	mysqli_stmt_execute($stmt_command);
	$result_command = mysqli_stmt_get_result($stmt_command);
	$row = mysqli_fetch_array($result_command, MYSQLI_ASSOC);
	if ($row) {
		$cliente = $row["Nome"];
		$codigo = $row["Codigo"];
		$abreviado = $row["Abreviado"];
		$clienteid = $row["ClienteID"];
		header("Location: editarcliente.php?cliente=$clienteid");
	}
}

if (isset($_POST['terminar'])) {  // Atualiza os dados do cliente
    $cliente = trim($_POST["cliente"]);
    $codigo = trim($_POST["codigo"]);
    $abreviado = trim($_POST["abreviado"]);

    if (empty($cliente)) {
        $cliente_err = "O nome do cliente é obrigatório.";
    }
    if (empty($codigo)) {
        $codigo_err = "O código do cliente é obrigatório.";
    }

    if (empty($cliente_err) && empty($codigo_err)) {
        // Atualiza o cliente
        $sql_update = "UPDATE tblclientes SET Nome = ?, Codigo = ?, Abreviado = ? WHERE ClienteID = ?";
        $stmt_update = mysqli_prepare($link, $sql_update);
        mysqli_stmt_bind_param($stmt_update, 'sssi', $cliente, $codigo, $abreviado, $clienteid);
        mysqli_stmt_execute($stmt_update);
        header("Refresh:0");
    }
}

// Função para buscar todos os locais de descarga de um cliente
function fetch_descargas($link, $clienteid) {
	$estado = 1;
    $sql_command = "SELECT * FROM tbldescargas WHERE Cliente = ? AND Estado = ?";
    $stmt = mysqli_prepare($link, $sql_command);
    mysqli_stmt_bind_param($stmt, 'ii', $clienteid, $estado);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    return $result;
}

// Função para alterar o estado de um local de descarga
if (isset($_POST['remove'])) {
	$username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
    $descarga_id = $_POST['descarga_id'];
    $estado = 0;
    $sql_alterar_estado = "UPDATE tbldescargas SET Estado = ?, edited_by = ?, edited_at = ? WHERE DescargasID = ?";
    $stmt_alterar_estado = mysqli_prepare($link, $sql_alterar_estado);
    mysqli_stmt_bind_param($stmt_alterar_estado, 'issi', $estado, $username, $currentTime, $descarga_id);
    mysqli_stmt_execute($stmt_alterar_estado);
    header("Refresh:0");
}

if (isset($_POST['adddescarga'])) {
    $username = isset($_SESSION['username']) ? $_SESSION['username'] : 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
    $descarga = trim($_POST["descarga"]);
    // Verifica se o campo 'descarga' não está vazio antes de inserir
    if (!empty($descarga)) {
        $estado = 1;
        $sql_unload = "INSERT INTO tbldescargas (Local, Cliente, Estado, Created_by, Created_at) VALUES (?, ?, ?, ?, ?)";
        $stmt_unload = mysqli_prepare($link, $sql_unload);
        mysqli_stmt_bind_param($stmt_unload, 'siiss', $descarga, $clienteid, $estado, $username, $currentTime);
        mysqli_stmt_execute($stmt_unload);
        header("Refresh:0");
    } else {
        // Se o campo 'descarga' estiver vazio, exibe mensagem de erro
        $descarga_err = "O local de descarga não pode estar vazio.";
    }
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
	<?php include 'header.php'; ?>
	<script>
		$(document).ready(function(){
			$('.searchcliente input[type="text"]').on("keyup input", function(){
				/* Get input value on change */
				var inputVal = $(this).val();
				var resultDropdown = $(this).siblings(".result");
				if(inputVal.length){
					$.get("searchcliente.php", {term: inputVal}).done(function(data){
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
	<style>
		.result p{
			margin: 0;
			padding: 7px 10px;
			border: 1px solid #CCCCCC;
			border-top: none;
			cursor: pointer;
		}
		.result p:hover{
			background: var(--superficie-2);
		}
	</style>
</head>
<body>
    <?php include "menu.php"; ?>
    <div class="container">
        <form method="post">
            <h2>Editar Cliente</h2>
            <div class="form-group row">
                <div class="searchcliente col">
                    <input type="text" class="form-control <?php echo (!empty($cliente_err)) ? 'is-invalid' : ''; ?>" name="cliente" autocomplete="off" placeholder="Procurar Cliente..." value="<?php echo htmlspecialchars($cliente); ?>" />
                    <div name="result" class="result"></div>
                    <span class="invalid-feedback"><?php echo htmlspecialchars($cliente_err); ?></span>
                </div>
                <div class="col">
                    <input type="submit" name="searchbutton" class="btn btn-primary" value="Procurar">
                </div>
            </div>
        </form>
        <form method="post">
            <!-- Informações do cliente -->
            <div class="form-group">
                <label><b>Código de Cliente</b></label>
                <input type="text" name="codigo" class="form-control <?php echo (!empty($codigo_err)) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($codigo); ?>" />
                <span class="invalid-feedback"><?php echo htmlspecialchars($codigo_err); ?></span>
            </div>
            <div class="form-group">
                <label><b>Nome do Cliente</b></label>
                <input type="text" name="cliente" class="form-control <?php echo (!empty($cliente_err)) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($cliente); ?>" />
                <span class="invalid-feedback"><?php echo htmlspecialchars($cliente_err); ?></span>
            </div>
            <div class="form-group">
                <label><b>Nome do Cliente Abreviado</b></label>
                <input type="text" name="abreviado" class="form-control" value="<?php echo htmlspecialchars($abreviado); ?>" />
            </div>
            <div class="p-2">
                <input type="submit" name="terminar" class="btn btn-primary" value="Atualizar Dados">
            </div>
        </form>


        <!-- Tabela com locais de descarga -->
        <h3>Locais de Descarga</h3>
        <table class="table table-sm">
            <thead>
                <tr>
                    <th scope="col">Descarga</th>
                </tr>
            </thead>
            <tbody>
                <?php
                    $descarga = fetch_descargas($link, $clienteid);
                    while ($row_descarga = mysqli_fetch_array($descarga, MYSQLI_ASSOC)) {
                        echo "<tr>";
                        echo "<td>" . htmlspecialchars($row_descarga['Local']) . "</td>";
                        echo "<td>
                            <form method='post'>
                                <input type='hidden' name='descarga_id' value='{$row_descarga['DescargasID']}'>
                                <button type='submit' name='remove' class='btn btn-warning'>Remover</button>
                            </form>
                        </td>";
                        echo "</tr>";
                    }
                ?>
				<tr>
                    <form method="post">
                        <td><input type="text" name="descarga" class="form-control" placeholder="Adicionar local de descarga" />
                        <span class="invalid-feedback"><?php echo isset($descarga_err) ? $descarga_err : ''; ?></span></td>
                        <td><button type="submit" name="adddescarga" class="btn btn-primary">Adicionar</button></td>
                    </form>
            </tbody>
        </table>
    </div>
</body>
</html>
