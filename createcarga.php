<?php
require_once "config.php";
checkAuth();
require_once __DIR__ . '/config.php';

// Verificar se o usuário está logado
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header("location: index.php");
    exit;
}

// Variáveis
$carga = $data = $obs = $idcliente = $cliente = "";
$errors = [];

// Função para obter o próximo ID de Carga
function getNextCargaID($link) {
    $sql = "SELECT MAX(CargasID) AS MaxCargas FROM tblcargas;";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_array($result, MYSQLI_ASSOC);
    return ($row["MaxCargas"] ?? 0) + 1;
}

// Função para obter o próximo número de Ordem
function getNextOrdem($link) {
    $sql = "SELECT MAX(Ordem) AS MaxOrdem FROM tblcargas;";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_array($result, MYSQLI_ASSOC);
    return ($row["MaxOrdem"] ?? 0) + 1;
}

// Função para gerar o identificador da Carga
function generateCargaIdentifier($link, $year) {
    $sql = "SELECT COUNT(*) AS cargas_count FROM tblcargas WHERE YEAR(timestamp) = ? AND Estado <> 0;";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_bind_param($stmt, "s", $year);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_array($result, MYSQLI_ASSOC);
    $cargas_seq = ($row["cargas_count"] ?? 0) + 1;
    return "CRG $year/$cargas_seq";
}

// Obter o próximo ID de Carga e Ordem
$cargasid = getNextCargaID($link);
$ordem = getNextOrdem($link);

// Gerar o identificador da Carga
$year = date("Y");
$carga = generateCargaIdentifier($link, $year);

// Verificar se há uma nota de produção associada
if (isset($_GET['nprod'])) {
    $nprodid = intval($_GET['nprod']);

    // Buscar detalhes da nota de produção
    $sql = "SELECT * FROM tblnprod WHERE NprodID = ?;";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_bind_param($stmt, "i", $nprodid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $npr = mysqli_fetch_array($result, MYSQLI_ASSOC);

    if ($npr) {
        $idcliente = $npr["Cliente"];

        // Buscar detalhes do cliente
        $sql = "SELECT * FROM tblclientes WHERE ClienteID = ?;";
        $stmt = mysqli_prepare($link, $sql);
        mysqli_stmt_bind_param($stmt, "i", $idcliente);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $cli = mysqli_fetch_array($result, MYSQLI_ASSOC);
        $cliente = $cli["Nome"];
    }
}

// Processar o formulário de criação da carga
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['addcarga'])) {
    $nomecliente = trim($_POST['cliente']);
    $data = trim($_POST['data']);
    $obs = trim($_POST['obs']);

    // Validar entradas
    if (empty($nomecliente)) {
        $errors[] = "Erro: É necessário indicar um cliente.";
    }
    if (empty($data)) {
        $errors[] = "Erro: A data é obrigatória.";
    }

    // Buscar o ID do cliente pelo nome
    if (empty($errors)) {
        $sql = "SELECT * FROM tblclientes WHERE Nome LIKE ?;";
        $stmt = mysqli_prepare($link, $sql);
        mysqli_stmt_bind_param($stmt, "s", $nomecliente);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_array($result, MYSQLI_ASSOC);

        if (!$row) {
            $errors[] = "Erro: Cliente não encontrado.";
        } else {
            $idcliente = $row['ClienteID'];
        }
    }

    // Criar a carga e adicionar os malotes
    if (empty($errors)) {
        $username = $_SESSION['username'] ?? 'Unknown User';
        $currentTime = date('Y-m-d H:i:s');
        $estado = 4;

        // Inserir a nova carga
        $sql = "INSERT INTO tblcargas (Carga, Cliente, Data, Nprod, Estado, Obs, Ordem, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?);";
        $stmt = mysqli_prepare($link, $sql);
        mysqli_stmt_bind_param($stmt, "sisiisiss", $carga, $idcliente, $data, $nprodid, $estado, $obs, $ordem, $username, $currentTime);

        if (mysqli_stmt_execute($stmt)) {
            // Buscar todos os registros da tblmalotesnprod para a nota de produção (Nprod)
            $sql = "SELECT Qty, Partsize, Travsize FROM tblmalotesnprod WHERE Nprod = ?;";
            $stmt = mysqli_prepare($link, $sql);
            mysqli_stmt_bind_param($stmt, "i", $nprodid);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
        
            // Processar cada registro da tblmalotesnprod
            while ($row = mysqli_fetch_array($result, MYSQLI_ASSOC)) {
                $qty = $row['Qty'];
                $partsize = $row['Partsize'];
                $travsize = $row['Travsize'];
        
                // Selecionar os primeiros Qty malotes da tblmalotes que correspondem aos tamanhos e não estão associados a uma carga
                $sql = "SELECT * FROM tblmalotes WHERE Carga = 0 AND Partsize = ? AND Travsize = ? LIMIT ?;";
                $stmt = mysqli_prepare($link, $sql);
                mysqli_stmt_bind_param($stmt, "ssi", $partsize, $travsize, $qty);
                mysqli_stmt_execute($stmt);
                $malotes_result = mysqli_stmt_get_result($stmt);
        
                // Associar cada malote à nova carga
                while ($malote = mysqli_fetch_array($malotes_result, MYSQLI_ASSOC)) {
                    $sql = "UPDATE tblmalotes SET Carga = ? WHERE MaloteID = ?;";
                    $stmt = mysqli_prepare($link, $sql);
                    mysqli_stmt_bind_param($stmt, "ii", $cargasid, $malote['MaloteID']);
                    mysqli_stmt_execute($stmt);
                }
            }
        
            // Atualizar o estado da nota de produção
            $update_nprod = "UPDATE tblnprod SET Estado = '3' WHERE NprodID = ?;";
            $stmt = mysqli_prepare($link, $update_nprod);
            mysqli_stmt_bind_param($stmt, "i", $nprodid);
            mysqli_stmt_execute($stmt);
        
            header("location: mainmenu.php");
            exit;
        } else {
            $errors[] = "Erro: Não foi possível criar a carga.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
	<?php include 'header.php'; ?>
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
        .error {
            color: red;
            font-weight: bold;
        }
    </style>
    <script>
        $(document).ready(function () {
            $('.searchcliente input[type="text"]').on("keyup input", function () {
                var inputVal = $(this).val();
                var resultDropdown = $(this).siblings(".result");
                if (inputVal.length) {
                    $.get("searchcliente.php", { term: inputVal }).done(function (data) {
                        resultDropdown.html(data);
                    });
                } else {
                    resultDropdown.empty();
                }
            });

            $(document).on("click", ".result p", function () {
                $(this).parents(".searchcliente").find('input[type="text"]').val($(this).text());
                $(this).parent(".result").empty();
            });
        });
    </script>
</head>
<body>
    <?php include "menu.php"; ?>
    <div class="container">
        <form method="post">
            <h2>Criar Carga</h2>
            <?php if (!empty($errors)): ?>
                <div class="error">
                    <?php foreach ($errors as $error): ?>
                        <p><?php echo $error; ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="form-group">
                <label><b>Carga</b></label>
                <input type="text" name="carga" class="form-control" value="<?php echo htmlspecialchars($carga); ?>" readonly>
            </div>
            <div class="form-group">
                <label><b>Cliente</b></label>
                <div class="form-group searchcliente">
                    <input type="text" name="cliente" class="form-control" value="<?php echo htmlspecialchars($cliente); ?>" required />
                    <div class="result"></div>
                </div>
            </div>
            <div class="form-group">
                <label><b>Data</b></label>
                <input type="date" name="data" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <div class="form-group">
                <label><b>Observações</b></label>
                <textarea name="obs" class="form-control"><?php echo htmlspecialchars($obs); ?></textarea>
            </div>
            <br>
            <div class="form-group">
                <input type="submit" name="addcarga" class="btn btn-primary" value="Criar Carga">
            </div>
        </form>
    </div>
</body>
</html>