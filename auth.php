<?php
// Iniciar sessão
session_start();

// Se o usuário já está logado via $_SESSION, redireciona
if (isset($_SESSION["loggedin"]) && $_SESSION["loggedin"] === true) {
    header("Location: mainmenu.php");
    exit;
}

// Se existir um cookie válido, recriar a sessão
if (isset($_COOKIE["user_session"])) {
    session_id($_COOKIE["user_session"]);
    session_start();
    $_SESSION["loggedin"] = true;
    header("Location: mainmenu.php");
    exit;
}
?>