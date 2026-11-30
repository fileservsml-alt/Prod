<?php
require_once "config.php"; // já faz session_start() com os parâmetros corretos

// Se já estiver logado, redireciona
if (isset($_SESSION["loggedin"]) && $_SESSION["loggedin"] === true) {
    header("Location: mainmenu.php");
    exit;
}

$login_err = "";
$username = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST["username"]);
    $password = trim($_POST["password"]);
    
    if (!empty($username) && !empty($password)) {
        $sql = "SELECT id, nome, username, password, auth FROM tblusers WHERE username = ?";
        
        if ($stmt = mysqli_prepare($link, $sql)) {
            mysqli_stmt_bind_param($stmt, "s", $username);
            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_store_result($stmt);
                
                if (mysqli_stmt_num_rows($stmt) == 1) {
                    mysqli_stmt_bind_result($stmt, $id, $nome, $username, $hashed_password, $auth);
                    if (mysqli_stmt_fetch($stmt)) {
                        if (password_verify($password, $hashed_password)) {
                            $_SESSION["loggedin"] = true;
                            $_SESSION["id"] = $id;
                            $_SESSION["username"] = $username;
                            $_SESSION["nome"] = $nome;
                            $_SESSION["auth"] = $auth;
                            $_SESSION['login_time'] = time();
                            
                            header("Location: mainmenu.php");
                            exit;
                        } else {
                            $login_err = "Usuário ou senha inválidos.";
                        }
                    }
                } else {
                    $login_err = "Usuário ou senha inválidos.";
                }
            }
            mysqli_stmt_close($stmt);
        }
        mysqli_close($link);
    } else {
        $login_err = "Preencha todos os campos.";
    }
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SML Login</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            background-image: url('img/capa.png');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            background-attachment: fixed;
            overflow: hidden;
            position: relative;
        }

        body::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(15, 23, 42, 0.25);
            z-index: 1;
        }

        .login-box {
            position: relative;
            width: 380px;
            padding: 50px 40px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 16px;
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.2);
            z-index: 10;
        }

        h2 {
            color: #ffffff;
            text-align: center;
            margin-bottom: 45px;
            font-weight: 500;
            letter-spacing: 2px;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
        }

        .input-group {
            position: relative;
            margin-bottom: 35px;
        }

        .input-group i {
            position: absolute;
            left: 0;
            top: 12px;
            color: rgba(255, 255, 255, 0.6);
            font-size: 16px;
            transition: 0.3s;
        }

        .input-group input {
            width: 100%;
            padding: 12px 5px 12px 30px;
            font-size: 15px;
            color: #ffffff;
            background: transparent;
            border: none;
            border-bottom: 1.5px solid rgba(255, 255, 255, 0.4);
            outline: none;
            transition: 0.3s;
        }

        .input-group label {
            position: absolute;
            top: 12px;
            left: 30px;
            color: rgba(255, 255, 255, 0.8);
            pointer-events: none;
            transition: 0.3s ease;
        }

        .input-group input:focus~label,
        .input-group input:valid~label {
            top: -18px;
            left: 0;
            font-size: 12px;
            color: #38bdf8;
            font-weight: 500;
        }

        .input-group input:focus~i,
        .input-group input:valid~i {
            color: #38bdf8;
        }

        .input-group input:focus {
            border-bottom: 1.5px solid #38bdf8;
        }

        .login-btn {
            width: 100%;
            padding: 14px;
            background: #0ea5e9;
            border: none;
            border-radius: 8px;
            color: #ffffff;
            font-size: 14px;
            font-weight: 600;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
        }

        .login-btn:hover {
            background: #0284c7;
            box-shadow: 0 10px 20px rgba(14, 165, 233, 0.3);
            transform: translateY(-1px);
        }

        .login-btn:active {
            transform: translateY(0);
        }

        .alert {
            background: rgba(220, 38, 38, 0.9);
            color: white;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="login-box">
        <?php if (!empty($login_err)): ?>
            <div class="alert"><?php echo $login_err; ?></div>
        <?php endif; ?>
        
        <form method="post" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>">
            <h2>LOGIN</h2>

            <div class="input-group">
                <i class="fas fa-user"></i>
                <input type="text" id="username" name="username" value="<?php echo $username; ?>" required>
                <label>Utilizador</label>
            </div>

            <div class="input-group">
                <i class="fas fa-lock"></i>
                <input type="password" id="password" name="password" required>
                <label>Password</label>
            </div>

            <button type="submit" class="login-btn">Entrar</button>
        </form>
    </div>
</body>
</html>