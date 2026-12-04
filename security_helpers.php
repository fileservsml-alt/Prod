<?php
/**
 * security_helpers.php
 * Funções globais de segurança (CSRF), validação de dados e mensagens flash.
 * Incluir este ficheiro no final do config.php:
 * require_once __DIR__ . '/security_helpers.php';
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Gera ou devolve o token CSRF atual da sessão.
 */
function gerarTokenCSRF(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Gera o campo HTML <input type="hidden"> com o token CSRF.
 */
function csrfField(): string {
    $token = htmlspecialchars(gerarTokenCSRF(), ENT_QUOTES, 'UTF-8');
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

/**
 * Valida o token CSRF recebido num pedido POST.
 * Termina a execução com erro 403 se o token for inválido ou ausente.
 */
function verificarCSRF(): void {
    $tokenEnviado = $_POST['csrf_token'] ?? '';
    $tokenSessao  = $_SESSION['csrf_token'] ?? '';

    if (empty($tokenEnviado) || empty($tokenSessao) || !hash_equals($tokenSessao, $tokenEnviado)) {
        http_response_code(403);
        error_log("Tentativa de pedido POST com token CSRF inválido. IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'desconhecido'));
        die("Erro de segurança (403): Pedido inválido ou sessão expirada. Por favor, recarregue a página e tente novamente.");
    }
}

/**
 * Valida se uma string corresponde a uma data válida no formato Y-m-d.
 */
function validarData(?string $data, string $fallback = ''): string {
    if (empty($data)) {
        return $fallback;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $data);
    if ($dt && $dt->format('Y-m-d') === $data) {
        return $data;
    }
    return $fallback;
}

/**
 * Valida se um número está dentro de um intervalo [min, max].
 */
function validarIntervalo(float $valor, float $min, float $max): bool {
    return ($valor >= $min && $valor <= $max);
}

/**
 * Guarda uma mensagem flash na sessão para ser exibida após redirecionamento (Padrão PRG).
 */
function setFlashMessage(string $mensagem, string $tipo = 'success'): void {
    $_SESSION['flash_message'] = [
        'texto' => $mensagem,
        'tipo'  => $tipo
    ];
}

/**
 * Obtém e limpa a mensagem flash da sessão, se existir.
 */
function getFlashMessage(): ?array {
    if (isset($_SESSION['flash_message'])) {
        $msg = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
        return $msg;
    }
    return null;
}