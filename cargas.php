<?php
require_once "config.php";
checkAuth();

$cliente_err = $carga_err = $data_err = "";
$username = $_SESSION['username'] ?? 'Unknown User';
$currentTime = date('Y-m-d H:i:s');
$output = ""; 

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['porCliente'])) {
        if (empty(trim($_POST["cliente"]))) {
            $cliente_err = "Tem que indicar um cliente.";
        } else {
            $cliente = trim($_POST["cliente"]);
            $sql = "SELECT ClienteID FROM tblclientes WHERE Nome = ?";
            if ($stmt = mysqli_prepare($link, $sql)) {
                mysqli_stmt_bind_param($stmt, "s", $cliente);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_bind_result($stmt, $idcliente);
                if (mysqli_stmt_fetch($stmt)) {
                    mysqli_stmt_close($stmt);
                    
                    $sql_insert = "SELECT * FROM tblcargas WHERE Cliente = ?";
                    if (!isset($_POST['incluir_anuladas'])) {
                        $sql_insert .= " AND Estado != 0";
                    }
                    if ($stmt_insert = mysqli_prepare($link, $sql_insert)) {
                        mysqli_stmt_bind_param($stmt_insert, "i", $idcliente);
                        mysqli_stmt_execute($stmt_insert);
                        $result_insert = mysqli_stmt_get_result($stmt_insert);
                        mysqli_stmt_close($stmt_insert);
                        
                        if ($result_insert && mysqli_num_rows($result_insert) > 0) {
                            $output .= "<h3>Resultados Encontrados:</h3>";
                            $output .= "<table class='table table-sm'>";
                            $output .= "<thead><tr class='table-primary'><th>Carga</th><th>Cliente</th><th>Medidas</th><th>Data de Carga</th><th>Estado</th></tr></thead><tbody>";
                            while ($row_insert = mysqli_fetch_assoc($result_insert)) {
                                $estadoClass = 'estado-' . $row_insert['Estado'];
                                $output .= '<tr class="' . $estadoClass . '">
                                                <td><a href="editarcarga.php?carga=' . $row_insert['CargasID'] . '">' . htmlspecialchars($row_insert['Carga']) . ' </a></td>
                                                <td>' . $cliente . '</td>
                                                <td>' . $row_insert['Partsize'] . '</td>
												<td>' . $row_insert['Loaded_at'] . '</td>
                                                <td>' . $row_insert['Estado'] . '</td>
                                            </tr>';
                            }
                            $output .= "</tbody></table>";
                        } else {
                            $output .= "<p>Nenhum resultado encontrado.</p>";
                        }
                    }
                } else {
                    $cliente_err = "Cliente não encontrado.";
                }
            }
        }
    }
    
    if (isset($_POST['porCarga'])) {
        if (empty(trim($_POST["carga"]))) {
            $carga_err = "Tem que indicar uma carga.";
        } else {
            $carga = trim($_POST["carga"]);
            $sql = "SELECT CargasID FROM tblcargas WHERE Carga = ?";
            if ($stmt = mysqli_prepare($link, $sql)) {
                mysqli_stmt_bind_param($stmt, "s", $carga);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_bind_result($stmt, $idcarga);
                if (mysqli_stmt_fetch($stmt)) {
                    mysqli_stmt_close($stmt);
                    if (!empty($idcarga)) {
                        header("location: editarcarga.php?carga=$idcarga");
                        exit;
                    } else {
                        $carga_err = "Carga não encontrada.";
                    }
                } else {
                    $carga_err = "Carga não encontrada.";
                }
                mysqli_stmt_close($stmt);
            }
        }
    }
    
    if (isset($_POST['porData'])) {
        if (empty($_POST["data_inicio"]) || empty($_POST["data_fim"])) {
            $data_err = "Tem que indicar um intervalo de datas.";
        } else {
            $data_inicio = date('Y-m-d', strtotime($_POST["data_inicio"]));
            $data_fim = date('Y-m-d', strtotime($_POST["data_fim"]));

            $sql = "SELECT * FROM tblcargas WHERE created_at BETWEEN ? AND ?";
            if (!isset($_POST['incluir_anuladas'])) {
                $sql .= " AND Estado != 0";
            }
            if ($stmt = mysqli_prepare($link, $sql)) {
                mysqli_stmt_bind_param($stmt, "ss", $data_inicio, $data_fim);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);

                if ($result && mysqli_num_rows($result) > 0) {
                    $output .= "<h3>Resultados Encontrados:</h3>";
                    $output .= "<table class='table table-sm'>";
                    $output .= "<thead><tr class='table-primary'><th>Carga</th><th>Cliente</th><th>Data de Carga</th><th>Obs</th></tr></thead><tbody>";
                    while ($row = mysqli_fetch_assoc($result)) {
                        $clienteid = $row['Cliente'];
                        $sql_cliente = "SELECT Nome FROM tblclientes WHERE ClienteID = ?";
                        if ($stmt_cliente = mysqli_prepare($link, $sql_cliente)) {
                            mysqli_stmt_bind_param($stmt_cliente, "i", $clienteid);
                            mysqli_stmt_execute($stmt_cliente);
                            mysqli_stmt_bind_result($stmt_cliente, $cliente);
                            mysqli_stmt_fetch($stmt_cliente);
                            mysqli_stmt_close($stmt_cliente);
                        }
                        $estadoClass = 'estado-' . $row['Estado'];
                        $output .= '<tr class="' . $estadoClass . '">
                                        <td><a href="editarcarga.php?carga=' . $row['CargasID'] . '">' . htmlspecialchars($row['Carga']) . ' </a></td>
                                        <td>' . $cliente . '</td>
                                        <td>' . $row['Loaded_at'] . '</td>
                                        <td>' . $row['Obs'] . '</td>
                                    </tr>';
                    }
                    $output .= "</tbody></table>";
                } else {
                    $output .= "<p>Nenhum resultado encontrado nesse intervalo de datas.</p>";
                }
                mysqli_stmt_close($stmt);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
	<?php include 'header.php'; ?>
	<script>
		$(document).ready(function(){
			function setupSearch(selector, url) {
				$(selector + ' input[type="text"]').on("keyup input", function(){
					var inputVal = $(this).val();
					var resultDropdown = $(this).siblings(".result");

					if (inputVal.length) {
						$.get(url, { term: inputVal }).done(function(data) {
							resultDropdown.html(data);
						});
					} else {
						resultDropdown.empty();
					}
				});

				$(document).on("click", selector + " .result p", function(){
					let selectedValue = $(this).text().trim();
					let inputField = $(this).closest(selector).find('input[type="text"]');

					inputField.val(selectedValue);
					$(this).parent(".result").empty();
					inputField.trigger("change"); // Garante que a mudança é reconhecida
				});
			}

			setupSearch('.searchcliente', 'searchcliente.php');
			setupSearch('.searchcarga', 'searchcarga.php');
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
		.estado-0 {
			background-color:rgb(252, 6, 6) !important;
		}
		.estado-5 {
			background-color:rgb(218, 241, 9) !important;
		}
		.estado-6 {
			background-color:rgb(61, 235, 18) !important;
		}
		.estado-7 {
			background-color:rgb(238, 177, 8) !important;
		}
	</style>
</head>
<body>
	<?php include "menu.php"; ?>
	<div class="container">
		<h2>Pesquisar Cargas</h2>
		<form method="post">
			<div class="row">
				<div class="col-5 form-group">
					<label><b>Cliente</b></label>
					<div class="searchcliente">
						<input type="text" class="form-control <?php echo (!empty($cliente_err)) ? 'is-invalid' : ''; ?>" name="cliente" autocomplete="off" placeholder="Pesquisar por Cliente..." />
						<div name="result" class="result"></div>
						<span class="invalid-feedback"><?php echo $cliente_err; ?></span>
					</div>
				</div>
				<div class="col-2 form-group">
					<br>
					<input type="checkbox" name="incluir_anuladas" id="incluir_anuladas">
					<label for="incluir_anuladas">Incluir anuladas</label>
				</div>
				<div class="col form-group">
					<br>
					<input type="submit" name="porCliente" class="btn btn-primary" value="Pesquisar por Cliente">
				</div>
			</div>
		</form>
		<form method="post">
			<div class="row">
				<div class="col-5 form-group">
					<label><b>Carga</b></label>
					<div class="searchcarga">
						<input type="text" class="form-control <?php echo (!empty($carga_err)) ? 'is-invalid' : ''; ?>" name="carga" autocomplete="off" placeholder="Pesquisar por Carga..." />
						<div name="result" class="result"></div>
						<span class="invalid-feedback"><?php echo $carga_err; ?></span>
					</div>
				</div>
				<div class="col form-group">
					<br>
					<input type="submit" name="porCarga" class="btn btn-primary" value="Pesquisar por Carga">
				</div>
			</div>
		</form>
		<form method="post">
			<div class="row">
				<div class="col-3 form-group">
					<label><b>Data Início</b></label>
					<input type="date" name="data_inicio" class="form-control <?php echo (!empty($data_err)) ? 'is-invalid' : ''; ?>" />
				</div>
				<div class="col-3 form-group">
					<label><b>Data Fim</b></label>
					<input type="date" name="data_fim" class="form-control <?php echo (!empty($data_err)) ? 'is-invalid' : ''; ?>" />
				</div>
				<div class="col-2 form-group">
					<br>
					<input type="checkbox" name="incluir_anuladas" id="incluir_anuladas">
					<label for="incluir_anuladas">Incluir anuladas</label>
				</div>
				<div class="col form-group">
					<br>
					<input type="submit" name="porData" class="btn btn-primary" value="Pesquisar por Intervalo de Datas">
				</div>
			</div>
			<span class="invalid-feedback"><?php echo $data_err; ?></span>
		</form>
	</div>
	<div class="container">
		<?php echo $output; ?>
	</div>
</body>
</html>
