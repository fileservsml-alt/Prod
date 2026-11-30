<?php
// Inicializa a sessão
require_once "config.php";
checkAuth();

// Inicializa variáveis
$part_qual = $part_num = $part_length = $part_width = $part_thick = "";
$trav_qual = $trav_num = $trav_length = $trav_width = $trav_thick = "";
$part_qual_err = $part_num_err = $part_length_err = $part_width_err = $part_thick_err = "";
$quantidade = $partsize = $travsize = "";
$mal_partsize = $mal_travsize = "";
$estado = 3;

// Função para validar e sanitizar entradas
function validate_input($field_name, &$error_field, $human_readable_name, $is_numeric = false) {
    if (empty(trim($_POST[$field_name]))) {
        $error_field = "Por favor, insira $human_readable_name.";
        return "";
    }
    $value = trim($_POST[$field_name]);
    if ($is_numeric && !is_numeric($value)) {
        $error_field = "$human_readable_name deve ser um número.";
        return "";
    }
    return htmlspecialchars($value);
}

// Processa o formulário quando enviado
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Valida as entradas principais
    $part_qual = validate_input("part_qual", $part_qual_err, "qualidade");
    $part_num = validate_input("part_num", $part_num_err, "quantidade", true);
    $part_length = validate_input("part_length", $part_length_err, "comprimento", true);
    $part_width = validate_input("part_width", $part_width_err, "largura", true);
    $part_thick = validate_input("part_thick", $part_thick_err, "espessura", true);

    // Coleta entradas adicionais
    $trav_qual = isset($_POST["trav_qual"]) ? htmlspecialchars(trim($_POST["trav_qual"])) : null;
    $trav_num = isset($_POST["trav_num"]) ? intval($_POST["trav_num"]) : null;
    $trav_length = isset($_POST["trav_length"]) ? htmlspecialchars(trim($_POST["trav_length"])) : null;
    $trav_width = isset($_POST["trav_width"]) ? htmlspecialchars(trim($_POST["trav_width"])) : null;
    $trav_thick = isset($_POST["trav_thick"]) ? htmlspecialchars(trim($_POST["trav_thick"])) : null;

    if ($trav_num == 0){
        $trav_qual = $trav_num = $trav_length = $trav_width = $trav_thick = null;
    }

    $quantidade = isset($_POST["quantidade"]) && is_numeric($_POST["quantidade"]) ? intval($_POST["quantidade"]) : 1;

    // Constrói strings de tamanho
    if ($part_qual == 1){
        $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick}";
    } else {
        $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
    }

    if ($trav_qual == 1){
        $travsize = $trav_num > 0 ? "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick}" : "";
    } else {
        $travsize = $trav_num > 0 ? "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª" : "";
    }

    $mal_partsize = "{$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
    $mal_travsize = $trav_num > 0 ? "{$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª" : "";

    $medida_part = "{$part_length}X{$part_width}X{$part_thick}";
    $medida_trav = ($trav_num > 0) ? "{$trav_length}X{$trav_width}X{$trav_thick}" : "";

    // Insere no banco de dados se não houver erros
    if (empty($part_qual_err) && empty($part_num_err) && empty($part_length_err) && empty($part_width_err) && empty($part_thick_err)) {
		$username = $_SESSION['username'] ?? 'Unknown User';
        $currentTime = date('Y-m-d H:i:s');
        $sql = "INSERT INTO tblmalotes (part_qual, part_num, part_length, part_width, part_thick, trav_qual, trav_num, trav_length, trav_width, trav_thick, estado, partsize, travsize, mal_partsize, mal_travsize, medida_part, medida_trav, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($link, $sql);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'iiiiiiiiiiissssssss', $part_qual, $part_num, $part_length, $part_width, $part_thick, $trav_qual, $trav_num, $trav_length, $trav_width, $trav_thick, $estado, $partsize, $travsize, $mal_partsize, $mal_travsize, $medida_part, $medida_trav, $username, $currentTime);

            for ($i = 0; $i < $quantidade; $i++) {
                if (!mysqli_stmt_execute($stmt)) {
                    echo "Erro: " . mysqli_error($link);
                    break;
                }
            }

            // Reseta as variáveis após a inserção bem-sucedida
            $part_qual = $part_num = $part_length = $part_width = $part_thick = "";
            $trav_qual = $trav_num = $trav_length = $trav_width = $trav_thick = "";
            $quantidade = "";
            $partsize = $travsize = "";
            $mal_partsize = $mal_travsize = "";

            mysqli_stmt_close($stmt);
        } else {
            echo "Erro ao preparar a declaração: " . mysqli_error($link);
        }
    }

    // Fecha a conexão com o banco de dados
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
        <h2>Criar Malotes</h2>
        <form method="post">
            <?php include "tabelamalotes.php"; ?>
            <?php if (!empty($part_qual_err) || !empty($part_num_err) || !empty($part_length_err) || !empty($part_width_err) || !empty($part_thick_err)): ?>
                <div class="alert alert-danger">
                    <?php echo $part_qual_err; ?>
                    <?php echo $part_num_err; ?>
                    <?php echo $part_length_err; ?>
                    <?php echo $part_width_err; ?>
                    <?php echo $part_thick_err; ?>
                </div>
            <?php endif; ?>
            <?php if ($_SERVER["REQUEST_METHOD"] == "POST" && empty($part_qual_err) && empty($part_num_err) && empty($part_length_err) && empty($part_width_err) && empty($part_thick_err)): ?>
                <div class="alert alert-success">
                    Malote criado com sucesso!
                </div>
            <?php endif; ?>
        </form>
    </div>
</body>
</html>