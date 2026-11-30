<?php
require_once __DIR__ . '/config.php';
require_once "config.php";

// Apenas administradores podem registar novos utilizadores
requerNivel(NIVEL_ADMIN);

$erros = [];
$sucesso = "";

$nome = "";
$username = "";
$auth_selecionado = NIVEL_UTILIZADOR;

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $nome = trim($_POST["nome"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirmar_password = $_POST["confirmar_password"] ?? "";
    $auth_selecionado = isset($_POST["auth"]) ? (int) $_POST["auth"] : NIVEL_UTILIZADOR;

    // --- Validações ---
    if ($nome === "") {
        $erros[] = "O nome é obrigatório.";
    } elseif (mb_strlen($nome) > 15) {
        $erros[] = "O nome não pode ter mais de 15 caracteres (limite da base de dados).";
    }

    if ($username === "") {
        $erros[] = "O username é obrigatório.";
    } elseif (mb_strlen($username) > 50) {
        $erros[] = "O username não pode ter mais de 50 caracteres.";
    } elseif (!preg_match('/^[a-zA-Z0-9._-]+$/', $username)) {
        $erros[] = "O username só pode conter letras, números, pontos, hífens e underscores.";
    }

    if (strlen($password) < 8) {
        $erros[] = "A password deve ter pelo menos 8 caracteres.";
    }

    if ($password !== $confirmar_password) {
        $erros[] = "As passwords não coincidem.";
    }

    $niveis_validos = [NIVEL_ADMIN, NIVEL_GESTOR, NIVEL_AUDITOR, NIVEL_UTILIZADOR, NIVEL_EMPILHADOR];
    if (!in_array($auth_selecionado, $niveis_validos, true)) {
        $erros[] = "Nível de permissão inválido.";
    }

    // --- Verificar se username já existe ---
    if (empty($erros)) {
        $sql = "SELECT id FROM tblusers WHERE username = ?";
        if ($stmt = mysqli_prepare($link, $sql)) {
            mysqli_stmt_bind_param($stmt, "s", $username);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);

            if (mysqli_stmt_num_rows($stmt) > 0) {
                $erros[] = "Já existe um utilizador com esse username.";
            }
            mysqli_stmt_close($stmt);
        }
    }

    // --- Inserir ---
    if (empty($erros)) {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        $sql = "INSERT INTO tblusers (Nome, username, password, auth) VALUES (?, ?, ?, ?)";
        if ($stmt = mysqli_prepare($link, $sql)) {
            mysqli_stmt_bind_param($stmt, "sssi", $nome, $username, $password_hash, $auth_selecionado);

            if (mysqli_stmt_execute($stmt)) {
                $sucesso = "Utilizador \"$nome\" registado com sucesso.";
                // limpar campos após sucesso
                $nome = "";
                $username = "";
                $auth_selecionado = NIVEL_UTILIZADOR;
            } else {
                $erros[] = "Erro ao registar utilizador. Tente novamente.";
            }
            mysqli_stmt_close($stmt);
        }
    }

    mysqli_close($link);
}

function nomeNivel($auth) {
    switch ((int) $auth) {
        case NIVEL_ADMIN:      return "Administrador";
        case NIVEL_GESTOR:     return "Gestor";
        case NIVEL_AUDITOR:    return "Auditor";
        case NIVEL_UTILIZADOR: return "Utilizador";
        case NIVEL_EMPILHADOR: return "Empilhador";
        default:               return "Desconhecido";
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registar Utilizador - SML</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-light">

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-6">

            <div class="d-flex align-items-center justify-content-between mb-4">
                <h3 class="mb-0"><i class="fas fa-user-plus me-2"></i>Registar Utilizador</h3>
                <a href="mainmenu.php" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-arrow-left me-1"></i>Voltar
                </a>
            </div>

            <?php if (!empty($erros)): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($erros as $erro): ?>
                            <li><?= htmlspecialchars($erro) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if (!empty($sucesso)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle me-1"></i><?= htmlspecialchars($sucesso) ?>
                </div>
            <?php endif; ?>

            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <form method="post" action="<?= htmlspecialchars($_SERVER["PHP_SELF"]) ?>" novalidate>

                        <div class="mb-3">
                            <label for="nome" class="form-label">Nome</label>
                            <input type="text" class="form-control" id="nome" name="nome"
                                   value="<?= htmlspecialchars($nome) ?>" maxlength="15" required>
                            <div class="form-text">Máximo 15 caracteres.</div>
                        </div>

                        <div class="mb-3">
                            <label for="username" class="form-label">Username</label>
                            <input type="text" class="form-control" id="username" name="username"
                                   value="<?= htmlspecialchars($username) ?>" maxlength="50" required>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control" id="password" name="password"
                                   minlength="8" required>
                            <div class="form-text">Mínimo 8 caracteres.</div>
                        </div>

                        <div class="mb-3">
                            <label for="confirmar_password" class="form-label">Confirmar Password</label>
                            <input type="password" class="form-control" id="confirmar_password"
                                   name="confirmar_password" minlength="8" required>
                        </div>

                        <div class="mb-4">
                            <label for="auth" class="form-label">Nível de Permissão</label>
                            <select class="form-select" id="auth" name="auth" required>
                                <option value="<?= NIVEL_ADMIN ?>" <?= $auth_selecionado == NIVEL_ADMIN ? 'selected' : '' ?>>
                                    Administrador
                                </option>
                                <option value="<?= NIVEL_GESTOR ?>" <?= $auth_selecionado == NIVEL_GESTOR ? 'selected' : '' ?>>
                                    Gestor
                                </option>
                                <option value="<?= NIVEL_AUDITOR ?>" <?= $auth_selecionado == NIVEL_AUDITOR ? 'selected' : '' ?>>
                                    Auditor
                                </option>
                                <option value="<?= NIVEL_UTILIZADOR ?>" <?= $auth_selecionado == NIVEL_UTILIZADOR ? 'selected' : '' ?>>
                                    Utilizador
                                </option>
                                <option value="<?= NIVEL_EMPILHADOR ?>" <?= $auth_selecionado == NIVEL_EMPILHADOR ? 'selected' : '' ?>>
                                    Empilhador
                                </option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-save me-1"></i>Registar Utilizador
                        </button>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>