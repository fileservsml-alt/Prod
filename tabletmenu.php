<?php
// Initialize the session
require_once "config.php";
checkAuth();
?>

    <nav class="navbar">
        <div class="nav-grupo">
            <button type="button" class="btn nav-btn btn-warning" onclick="history.back()">
                <i class="bi bi-arrow-left"></i> Voltar
            </button>
            <button type="button" class="btn nav-btn btn-success" onclick="window.location.href='tablethome.php';">
                <i class="bi bi-house"></i> Início
            </button>
        </div>
        <div class="user-info">
            <?php if (!eEmpilhador()): ?>
            <button type="button" class="btn nav-btn btn-outline-light" onclick="window.location.href='mainmenu.php';" aria-label="Menu principal">
                <i class="bi bi-display"></i>
            </button>
            <?php endif; ?>
            <span class="btn nav-btn btn-light disabled"><i class="bi bi-person-circle"></i> <?php echo htmlspecialchars($_SESSION['nome']); ?></span>
            <button type="button" class="btn nav-btn btn-danger" onclick="location.href='logout.php'" aria-label="Sair">
                <i class="bi bi-power"></i> Sair
            </button>
        </div>
    </nav>
