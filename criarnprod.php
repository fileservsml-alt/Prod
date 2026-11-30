<?php
// Initialize the session
require_once "config.php";

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

checkAuth();

$cliente_err = "";

// Fetch the maximum NprodID and Ordem
$sql = "SELECT MAX(NprodID) AS MaxNprod, MAX(Ordem) AS MaxOrdem FROM tblnprod;";
if ($result = mysqli_query($link, $sql)) {
    $row = mysqli_fetch_assoc($result);
    $nprodid = $row["MaxNprod"] + 1;
    $ordem = $row["MaxOrdem"] + 1;
} else {
    die("Error fetching max NprodID and Ordem: " . mysqli_error($link));
}

if (isset($_POST['addmalotes'])) {
    // Validate cliente
    if (empty(trim($_POST["cliente"]))) {
        $cliente_err = "Indique um cliente.";
    } else {
        $cliente = trim($_POST["cliente"]);
    }

    if (empty($cliente_err)) {
        // Fetch ClienteID
        $sql = "SELECT ClienteID, Codigo FROM tblclientes WHERE Nome = ? AND Estado = 1";
        if ($stmt = mysqli_prepare($link, $sql)) {
            mysqli_stmt_bind_param($stmt, "s", $cliente);
            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_store_result($stmt);
                if (mysqli_stmt_num_rows($stmt) == 1) {
                    mysqli_stmt_bind_result($stmt, $idcliente, $codigo);
                    mysqli_stmt_fetch($stmt);
                } else {
                    $cliente_err = "Cliente não encontrado.";
                }
            } else {
                die("Erro ao procurar o Cliente com o ID: " . mysqli_error($link));
            }
            mysqli_stmt_close($stmt);
        }

        if (empty($cliente_err)) {
            // Definir $ht com base no código do cliente
            if (substr($codigo, 0, 1) == 'C') {
                $ht = 0;
            } else {
                $ht = 1;
            }
            $pedido = $obs = "";
            $sql = "INSERT INTO tblnprod (Cliente, Data, Pedido, Obs, Ordem, Estado, HT, Entrega, Descarga, Peso, created_by, created_at) VALUES (?, ?, ?, ?, ?, '1', ?, '0', '0', '0', ?, ?)";
			if ($stmt = mysqli_prepare($link, $sql)) {
				$username = $_SESSION['username'] ?? 'Unknown User';
				$data = $currenttime = date('Y-m-d H:i:s');
				mysqli_stmt_bind_param($stmt, "isssiiss", $idcliente, $data, $pedido, $obs, $ordem, $ht, $username, $currenttime);
                if (mysqli_stmt_execute($stmt)) {
                    // Obtem o ID da nota de produção recém-criada
                    $nprodid = mysqli_insert_id($link);
                
                    // Insere uma nova carga associada ao mesmo cliente e data
                    $sql_carga = "INSERT INTO tblcargas (Nprod, Cliente, Data, Estado, created_by, created_at) VALUES (?, ?, ?, 1, ?, ?)";
                    if ($stmt_carga = mysqli_prepare($link, $sql_carga)) {
                        mysqli_stmt_bind_param($stmt_carga, "iisss", $nprodid, $idcliente, $data, $username, $currenttime);
                        if (!mysqli_stmt_execute($stmt_carga)) {
                            die("Erro ao inserir carga: " . mysqli_error($link));
                        }
                        mysqli_stmt_close($stmt_carga);
                    }
                
                    // Redireciona para edição da nota
                    header("location: editarnprod.php?nprod=$nprodid");
                    exit;
                } else {
                    die("Erro ao inserir nota de produção: " . mysqli_error($link));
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
        $('.searchcliente input[type="text"]').on("keyup input", function(){
            var inputVal = $(this).val();
            var resultDropdown = $(this).siblings(".result");
            if (inputVal.length) {
                $.get("searchcliente.php", {term: inputVal, filter: 'active'}).done(function(data){
                    resultDropdown.html(data);
                });
            } else {
                resultDropdown.empty();
            }
        });

        $(document).on("click", ".result p", function(){
            $(this).parents(".searchcliente").find('input[type="text"]').val($(this).text());
            $(this).parent(".result").empty();
        });
    });
    </script>
    <style>
    .result p {
        margin: 0;
        padding: 7px 10px;
        border: 1px solid #CCCCCC;
        border-top: none;
        cursor: pointer;
    }
    .result p:hover {
        background: var(--superficie-2);
    }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>
    <div class="container">
        <form method="post">
            <h2>Criar Nota de Produção</h2>
            <div class="row">
                <div class="col-5 form-group">
                    <label><b>Cliente</b></label>
                    <div class="searchcliente">
                        <input type="text" class="form-control <?php echo (!empty($cliente_err)) ? 'is-invalid' : ''; ?>" name="cliente" autocomplete="off" placeholder="Procurar Cliente..." />
                        <div class="result"></div>
                        <span class="invalid-feedback"><?php echo $cliente_err; ?></span>
                    </div>
                </div>
                <div class="col form-group">
                    <br>
                    <input type="submit" name="addmalotes" class="btn btn-primary" value="Adicionar Malotes">
                </div>
            </div>
        </form>
    </div>
</body>
</html>