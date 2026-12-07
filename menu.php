<?php
$alerta_sem_agendamento = 0;
$alerta_agendadas_2sem  = 0;

$sql_alerta = "SELECT
        SUM(CASE WHEN DataEntrega IS NULL THEN 1 ELSE 0 END) AS SemAgendamento,
        SUM(CASE WHEN DataEntrega IS NOT NULL
                      AND DataEntrega BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY)
                 THEN 1 ELSE 0 END) AS AgendadasProximas2Semanas
    FROM tblnprod
    WHERE Estado = 1 AND planeada = 0";

if ($result_alerta = mysqli_query($link, $sql_alerta)) {
    $row_alerta = mysqli_fetch_assoc($result_alerta);
    $alerta_sem_agendamento = (int)($row_alerta['SemAgendamento'] ?? 0);
    $alerta_agendadas_2sem  = (int)($row_alerta['AgendadasProximas2Semanas'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="pt">
<body>
    <style>
        .dropend .dropdown-menu {
            top: 0;
            left: 100%;
            margin-top: -1px;
        }

        .alertas-bar .container-fluid {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            padding-top: 8px;
            padding-bottom: 8px;
        }

        .alerta-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 16px;
            border-radius: 999px;
            font-weight: 600;
            font-size: 0.9rem;
            text-decoration: none;
            border: 1px solid transparent;
            transition: transform 0.15s ease;
        }

        .alerta-pill:hover {
            transform: translateY(-1px);
            text-decoration: none;
        }

        .alerta-pill i {
            font-size: 1rem;
        }

        .alerta-pill .valor-num {
            font-size: 1.05rem;
            font-weight: 800;
            min-width: 1.2em;
            text-align: center;
        }

        .alerta-pill.alerta-ativo {
            background: #fdecea;
            color: #dc3545;
            border-color: #f5c2c7;
            animation: pulseAlerta 1.6s infinite;
        }

        .alerta-pill.alerta-ok {
            background: #eafaf1;
            color: #198754;
            border-color: #b7e4c7;
        }

        @keyframes pulseAlerta {
            0%   { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.45); }
            70%  { box-shadow: 0 0 0 9px rgba(220, 53, 69, 0); }
            100% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); }
        }
    </style>
<nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="mainmenu.php">
                <img src="img/SLamelasLogo.webp" alt="SML Logo" class="d-inline-block align-top">
            </a>
            <button class="navbar-toggler navbar-toggler-right" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarSupportedContent">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <?php if (podeVerPrecos()): ?>
                        <li class="nav-item dropdown"><a class="nav-link dropdown-item" href="criarnprod.php">Nota de Produção</a></li>
                        <li class="nav-item dropdown"><a class="nav-link dropdown-item" href="update_estado_cargas.php">Cargas</a></li>
                        <li class="nav-item dropdown"><a class="nav-link dropdown-item" href="editmalote.php">Malotes</a></li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Lotes">Lotes</a>
                            <ul class="dropdown-menu">
                                <li class="dropend"><a class="nav-link dropdown-item" href="editarlote.php">Gerir Lotes</a></li>
                                <li class="dropend"><a class="nav-link dropdown-item" href="passaportes.php">Atribuir Passaportes</a></li>
                            </ul>
                        </li>
                    <?php endif; ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Entidades</a>
                        <ul class="dropdown-menu">
                            <?php if (podeVerPrecos()): ?>
                            <li class="dropend"><a class="nav-link dropdown-item" href="gestao_clientes.php">Clientes</a></li>
                            <?php endif; ?>
                            <li class="dropend"><a class="nav-link dropdown-item" href="fornecedores.php">Fornecedores</a></li>
                            <?php if (podeVerPrecos()): ?>
                            <li class="dropend"><a class="nav-link dropdown-item" href="gestao_transportadores.php">Transportadores</a></li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Certificação</a>
                        <ul class="dropdown-menu">
                            <li class="dropend"><a class="nav-link dropdown-item" href="rolaria.php">Entrada de Rolaria</a></li>
                            <li class="dropend"><a class="nav-link dropdown-item" href="conversao.php">Fatores de Conversão</a></li>
                            <li class="dropend"><a class="nav-link dropdown-item" href="especies.php">Espécies</a></li>
                            <li class="dropend"><a class="nav-link dropdown-item" href="gestao_vendas.php">Registar Saídas</a></li>
                            <li class="dropend"><a class="nav-link dropdown-item" href="dashboard.php">Consultar Saldos</a></li>
                            <li class="dropend"><a class="nav-link dropdown-item" href="balanco_cert.php">Balanço de Certificação</a></li>
                        </ul>
                    </li>
                    <?php if (podeVerPrecos()): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Listagens">Listagens</a>
                        <ul class="dropdown-menu">
                            <li class="dropend"><a class="nav-link dropdown-item" href="madeirasemcliente.php">Madeira sem Cliente</a></li>
                            <li class="dropend"><a class="nav-link dropdown-item" href="resumoprod.php">Resumo de Produção Diária</a></li>
                            <li class="dropend"><a class="nav-link dropdown-item" href="casca.php">Casca</a></li>
                            <li class="dropend"><a class="nav-link dropdown-item" href="rolaria_stats.php">Estatíticas Rolaria/Certificação</a></li>
                            <li class="dropend"><a class="nav-link dropdown-item" href="inventario.php">Inventário</a></li>
                            <li class="dropend"><a class="nav-link dropdown-item" href="inventario_mensal.php">Inventário Mensál</a></li>
                            <li class="dropend"><a class="nav-link dropdown-item" href="optimizacao.php">Optimização de Rolaria</a></li>
                            <li class="dropend"><a class="nav-link dropdown-item" href="layoutmalotes.php">Layout dos Malotes</a></li>
                            <?php if (podeVerTestes()): ?>
                                <li class="dropend"><a class="nav-link dropdown-item" href="import_report.php">Relatório de importação</a></li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    <?php endif; ?>
                </ul>
                <ul class="navbar-nav ms-auto mb-2 mb-lg-0 d-flex align-items-center">
                    <div class="alertas-bar">
                        <?php if (podeVerPrecos()): ?>
                        <div class="container-fluid">
                            <a href="calendarionprod.php" title="sem agendamento" class="alerta-pill <?php echo $alerta_sem_agendamento > 0 ? 'alerta-ativo' : 'alerta-ok'; ?>">
                                <i class="bi <?php echo $alerta_sem_agendamento > 0 ? 'bi-calendar-x-fill' : 'bi-calendar-check'; ?>"></i>
                                <span class="valor-num"><?php echo $alerta_sem_agendamento; ?></span>
                            </a>
                            <a href="calendarionprod.php" title="sem planeamento" class="alerta-pill <?php echo $alerta_agendadas_2sem > 0 ? 'alerta-ativo' : 'alerta-ok'; ?>">
                                <i class="bi <?php echo $alerta_agendadas_2sem > 0 ? 'bi-alarm-fill' : 'bi-check-circle'; ?>"></i>
                                <span class="valor-num"><?php echo $alerta_agendadas_2sem; ?></span>
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex align-items-center">
                        <button type="button" id="theme-toggle" class="btn btn-outline-secondary me-2" title="Mudar para tema escuro" aria-label="Alternar tema claro/escuro"><i class="bi bi-moon"></i></button>
                        <?php if (podeVerTestes()): ?>
                            <button class="btn btn-outline-warning me-2" onclick="window.location.href='testes/mainmenu.php';">
                                <i class="bi bi-wrench-adjustable-circle"></i> Testes
                            </button>
                        <?php endif; ?>
                        <?php if (podeVerPrecos()): ?>
                        <button class="btn btn-outline-primary me-2" onclick="window.location.href='tablethome.php';">
                            <i class="bi bi-tablet"></i> Tablet
                        </button>
                        <?php endif; ?>
                    </div>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle bi bi-person-circle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?php echo htmlspecialchars($_SESSION['nome']); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <?php if (podeVerTestes()): ?>
                                <li class="dropend"><a class="nav-link dropdown-item" href="registar_users.php">Registar Utilizador</a></li>
                            <?php endif; ?>
                            <?php if (podeVerPrecos()): ?>
                                <li class="dropend"><a class="nav-link dropdown-item" href="gerir_contactos.php">Gerir Contactos</a></li>
                            <?php endif; ?>
                            <li><a class="dropdown-item bi bi-power text-danger" href="logout.php"> Sair</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
</body>
</html>
<script src="js/theme.js"></script>
<script>
    setInterval(function() {
        $.get('keepalive.php');
    }, 5 * 60 * 1000);
    document.querySelectorAll('.dropend').forEach(function(item) {
        item.addEventListener('mouseenter', function() {
            let dropdown = new bootstrap.Dropdown(this.querySelector('.dropdown-toggle'));
            dropdown.show();
        });
        item.addEventListener('mouseleave', function() {
            let dropdown = bootstrap.Dropdown.getInstance(this.querySelector('.dropdown-toggle'));
            if(dropdown) dropdown.hide();
        });
    });
</script>