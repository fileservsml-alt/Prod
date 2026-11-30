<?php
//checkAuth();
// Se o usuário já estiver logado, redireciona para o menu principal
if (isset($_SESSION["loggedin"]) && $_SESSION["loggedin"] === true) {
    header("Location: mainmenu.php");
    exit;
} else {
    header("Location: login.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="UTF-8">
    <title>Bem-vindo</title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
        body {
            font: 16px sans-serif;
            text-align: center;
            background: url('img/background.jpg') no-repeat center center fixed;
            background-size: cover;
            color: white;
            height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .container {
            max-width: 500px;
            background: rgba(0, 0, 255, 0.6);
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0px 6px 15px rgba(0, 0, 0, 0.4);
            opacity: 0;
            transform: translateY(-20px);
            animation: fadeIn 1s forwards;
        }
        @keyframes fadeIn {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .logo {
            width: 500px;
            max-width: 90%;
            height: auto;
            margin-bottom: 20px;
            opacity: 0;
            transform: scale(0.8);
            animation: fadeInLogo 1s forwards 0.5s;
        }
        @keyframes fadeInLogo {
            to {
                opacity: 1;
                transform: scale(1);
            }
        }
        .btn-custom {
            background: linear-gradient(45deg, #ff9800, #ff5722);
            border: none;
            padding: 12px 25px;
            font-size: 18px;
            font-weight: bold;
            color: white;
            border-radius: 8px;
            transition: background 0.3s, transform 0.2s, box-shadow 0.3s;
            text-shadow: 1px 1px 5px rgba(0, 0, 0, 0.2);
        }
        .btn-custom:hover {
            background: linear-gradient(45deg, #e68900, #d84315);
            transform: scale(1.07);
            box-shadow: 0px 4px 12px rgba(255, 152, 0, 0.4);
        }
        @media (max-width: 768px) {
            .container {
                width: 90%;
                padding: 30px;
            }
            .logo {
                width: 200px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <img src="img/SLamelasLogo.png" alt="Logo da Empresa" class="logo">
        <h1>Bem-vindo</h1>
        <h5>Sistema de Gestão de Produção</h5>
        <p>Para aceder, clique no botão abaixo:</p>
        <a href="login.php" class="btn btn-custom">Fazer Login</a>
    </div>
</body>
</html>
