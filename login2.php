<?php
// Iniciar a sessão
//session_start();

// Regenerar ID da sessão para segurança
//session_regenerate_id(true);

// Se já estiver logado, redireciona para o menu principal
if (isset($_SESSION["loggedin"]) && $_SESSION["loggedin"] === true) {
    header("Location: mainmenu.php");
    exit;
}

// Forçar HTTPS apenas se não estiver em localhost
if (!isset($_SERVER['HTTPS']) && $_SERVER['HTTP_HOST'] !== 'localhost') {
    header("Location: https://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);
    exit;
}

// Incluir configuração do banco de dados
require_once "config.php";

// Inicializar variáveis
$username = $password = "";
$username_err = $password_err = $login_err = "";

// Bloqueio temporário após 5 tentativas falhas
if (!isset($_SESSION["login_attempts"])) {
    $_SESSION["login_attempts"] = 0;
}
if (!isset($_SESSION["lockout_time"])) {
    $_SESSION["lockout_time"] = 0;
}

// Verifica se o tempo de bloqueio expirou
if (time() < $_SESSION["lockout_time"]) {
    $login_err = "Muitas tentativas falhas. Tente novamente em " . ($_SESSION["lockout_time"] - time()) . " segundos.";
} elseif ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Verifica as credenciais
    if ($_SESSION["login_attempts"] < 5) {
        // Validação de entrada
        if (empty(trim($_POST["username"]))) {
            $username_err = "Insira o nome de usuário.";
        } else {
            $username = htmlspecialchars(trim($_POST["username"]));
        }

        if (empty(trim($_POST["password"]))) {
            $password_err = "Insira a senha.";
        } else {
            $password = trim($_POST["password"]);
        }

        if (empty($username_err) && empty($password_err)) {
            $sql = "SELECT id, nome, username, password, auth FROM tblusers WHERE username = ?";

            if ($stmt = mysqli_prepare($link, $sql)) {
                mysqli_stmt_bind_param($stmt, "s", $username);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_store_result($stmt);

                    if (mysqli_stmt_num_rows($stmt) == 1) {
                        mysqli_stmt_bind_result($stmt, $id, $nome, $username, $hashed_password, $auth);
                        if (mysqli_stmt_fetch($stmt)) {
                            if (password_verify($password, $hashed_password)) {
                                $_SESSION["login_attempts"] = 0;
                                $_SESSION["loggedin"] = true;
                                $_SESSION["id"] = $id;
                                $_SESSION["username"] = $username;
                                $_SESSION["nome"] = $nome;
                                $_SESSION["auth"] = $auth;
                                $_SESSION['login_time'] = time();

                                header("Location: mainmenu.php");
                                exit;
                            } else {
                                $_SESSION["login_attempts"]++;
                                $login_err = "Usuário ou senha inválidos.";
                            }
                        }
                    } else {
                        $_SESSION["login_attempts"]++;
                        $login_err = "Usuário ou senha inválidos.";
                    }
                } else {
                    $login_err = "Erro no sistema. Tente novamente.";
                }
                mysqli_stmt_close($stmt);
            }
        }
    } else {
        $_SESSION["lockout_time"] = time() + 60; // Bloqueia por 1 minuto
        $login_err = "Muitas tentativas falhas. Aguarde 1 minuto.";
    }
}

mysqli_close($link);
?>

<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="UTF-8">
    <title>Login</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
        body {
            font-family: 'Arial', sans-serif;
            background: url('img/background.jpg') no-repeat center center fixed;
            background-size: cover;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
        }
        .login-container {
            background: rgba(0, 0, 255, 0.6);
            padding: 40px;
            border-radius: 10px;
            color: white;
            text-align: center;
            width: 350px;
            box-shadow: 0px 4px 10px rgba(0, 0, 0, 0.4);
            animation: fadeIn 1s ease-in-out;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .btn-custom {
            background: linear-gradient(45deg, #ff9800, #ff5722);
            border: none;
            padding: 10px 20px;
            font-size: 18px;
            color: white;
            border-radius: 5px;
            transition: all 0.3s ease;
        }
        .btn-custom:hover {
            background: linear-gradient(45deg, #e68900, #d84315);
            transform: scale(1.05);
            box-shadow: 0px 4px 12px rgba(255, 152, 0, 0.4);
        }
        .invalid-feedback {
            color: #ffcccb;
        }
        @media (max-width: 768px) {
            .login-container {
                width: 90%;
                padding: 30px;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <h2>Login</h2>
        <p>Insira as suas credenciais para acessar o sistema.</p>

        <?php if (!empty($login_err)) { ?>
            <div class="alert alert-danger"><?php echo $login_err; ?></div>
        <?php } ?>

        <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
            <div class="mb-3">
                <label class="form-label">Utilizador</label>
                <input type="text" name="username" class="form-control <?php echo (!empty($username_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $username; ?>">
                <div class="invalid-feedback"><?php echo $username_err; ?></div>
            </div>
            <div class="mb-3">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control <?php echo (!empty($password_err)) ? 'is-invalid' : ''; ?>">
                <div class="invalid-feedback"><?php echo $password_err; ?></div>
            </div>
            <div class="d-grid">
                <button type="submit" class="btn btn-custom">Entrar</button>
            </div>
        </form>
    </div>
</body>
</html>
