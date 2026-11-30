<?php
// Configurações de conexão
define('DB_SERVER', 'localhost');
define('DB_USERNAME', 'DB_USERNAME');
define('DB_PASSWORD', 'DB_PASSWORD*');
define('DB_NAME', 'producao');
define('DB_NET', 'prodsml');

// Configurações de sessão para 24 horas
ini_set('session.gc_maxlifetime', 86400);  // 86400 segundos = 24 horas
ini_set('session.cookie_lifetime', 86400); // Cookie expira em 24 horas

// Configurações seguras de cookies
$is_cli = (php_sapi_name() === 'cli');

session_set_cookie_params([
    'lifetime' => 86400,
    'path' => '/',
    'domain' => isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '',
    'secure' => !$is_cli,     // HTTPS só se for via web
    'httponly' => true,
    'samesite' => 'Lax'
]);

// Iniciar sessão
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Conectar à base de dados de produção
$link = mysqli_connect(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
if($link === false){
    die("Conexão falhou: " . mysqli_connect_error());
}

// Conectar à base de dados de rede
$linknet = mysqli_connect(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NET);
if($linknet === false){
    die("Conexão falhou: " . mysqli_connect_error());
}

// Função para verificar autenticação (opcional, pode ser incluída em outro arquivo)
function checkAuth() {
    if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
        header("location: index.php");
        exit;
    }
    
    // Verificar se a sessão ainda está dentro do período de 24 horas
    if (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time'] > 86400)) {
        session_unset();
        session_destroy();
        header("location: index.php");
        exit;
    }
}

// Parte para Enviar Mensagens OpenWA
define('OPENWA_BASE_URL', 'OPENWA_BASE_URL');
define('OPENWA_API_KEY', 'OPENWA_API_KEY');
define('OPENWA_SESSION_ID', 'OPENWA_SESSION_ID');
define('OPENWA_CHATID', 'OPENWA_CHATID');
define('OPENWA_CHATID_LINHA', 'OPENWA_CHATID_LINHA');

// Parte para gerir roles
define('NIVEL_ADMIN', 1);
define('NIVEL_GESTOR', 5);
define('NIVEL_AUDITOR', 6);
define('NIVEL_UTILIZADOR', 9);
define('NIVEL_EMPILHADOR', 10);

function estaLogado() {
    return isset($_SESSION["loggedin"]) && $_SESSION["loggedin"] === true;
}

function nivelAtual() {
    return $_SESSION['auth'] ?? NIVEL_UTILIZADOR; // por defeito, o menos privilegiado
}

function requerLogin() {
    if (!estaLogado()) {
        header("Location: login.php");
        exit;
    }
}

// nivelMinimo aqui significa "o mais permissivo exigido"
// ex: requerNivel(NIVEL_GESTOR) deixa passar gestor (5) e admin (1), mas não utilizador (10)
function requerNivel($nivelMaximo) {
    requerLogin();
    if (nivelAtual() > $nivelMaximo) {
        http_response_code(403);
        die('Acesso negado. Não tem permissões suficientes.');
    }
}

function podeVerTestes() {
    return nivelAtual() <= NIVEL_ADMIN; // 1 ou 5, não 10
}

function podeVerPrecos() {
    return nivelAtual() <= NIVEL_GESTOR; // 1 ou 5, não 10
}

function eAdmin() {
    return nivelAtual() === NIVEL_ADMIN;
}

function eEmpilhador() {
    return nivelAtual() === NIVEL_EMPILHADOR;
}

function eAuditor() {
    return nivelAtual() === NIVEL_AUDITOR;
}
?>