<?php
require_once "config.php";
checkAuth();

$loteid = intval($_GET['loteid']);

// Obter informações do lote
$sql = "SELECT * FROM tbllotes WHERE LoteID = ?";
if ($stmt = mysqli_prepare($link, $sql)) {
    mysqli_stmt_bind_param($stmt, "i", $loteid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $lote_info = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
}

// Contar malotes no lote
$sql_count = "SELECT COUNT(*) AS malotes_count FROM tblmalotes WHERE Lote = ? AND Estado != 0";
if ($stmt = mysqli_prepare($link, $sql_count)) {
    mysqli_stmt_bind_param($stmt, "i", $loteid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    $malotes_count = $row['malotes_count'];
    mysqli_stmt_close($stmt);
}

// Adicionar malotes - Fase de Confirmação
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['preview_add'])) {
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
    $sql_commands = [];
    
    foreach ($_POST as $key => $value) {
        if (strpos($key, 'quantidade_') === 0) {
            $quantidade = intval($value);
            if ($quantidade <= 0) continue;

            $grupo = str_replace('quantidade_', '', $key);
            $ids = $_POST["ids_$grupo"];
            $ids_array = explode(',', $ids);
            $quantidade = min($quantidade, count($ids_array));
            $ids_to_add = array_slice($ids_array, 0, $quantidade);

            foreach ($ids_to_add as $malote_id) {
                $sql = "UPDATE tblmalotes SET Lote = $loteid, edited_by = '$username', edited_at = '$currentTime' WHERE MaloteID = $malote_id";
                $sql_commands[] = $sql;
            }
        }
    }
    
    $_SESSION['pending_commands'] = $sql_commands;
    $_SESSION['pending_action'] = 'add';
    $_SESSION['pending_loteid'] = $loteid;
}

// Confirmar e executar adição de malotes
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['confirm_add'])) {
    if (isset($_SESSION['pending_commands']) && $_SESSION['pending_action'] == 'add') {
        $username = $_SESSION['username'] ?? 'Unknown User';
        
        foreach ($_SESSION['pending_commands'] as $sql) {
            mysqli_query($link, $sql);
        }
        
        unset($_SESSION['pending_commands']);
        unset($_SESSION['pending_action']);
        $loteid = $_SESSION['pending_loteid'];
        unset($_SESSION['pending_loteid']);
        
        $_SESSION['mensagem'] = "Malotes adicionados com sucesso!";
        header("Location: tableteditarlote2.php?loteid=$loteid");
        exit;
    }
}

// Cancelar adição de malotes
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['cancel_add'])) {
    unset($_SESSION['pending_commands']);
    unset($_SESSION['pending_action']);
    unset($_SESSION['pending_loteid']);
    $loteid = $_GET['loteid'];
    header("Location: tableteditarlote2.php?loteid=$loteid");
    exit;
}

// Remover malotes - Fase de Confirmação
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['preview_remove'])) {
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
    $sql_commands = [];
    
    foreach ($_POST as $key => $value) {
        if (strpos($key, 'quantidade_remover_') === 0) {
            $quantidade = intval($value);
            if ($quantidade <= 0) continue;

            $grupo = str_replace('quantidade_remover_', '', $key);
            $ids = $_POST["ids_remover_$grupo"];
            $ids_array = explode(',', $ids);
            $quantidade = min($quantidade, count($ids_array));
            $ids_to_remove = array_slice($ids_array, 0, $quantidade);

            foreach ($ids_to_remove as $malote_id) {
                $sql = "UPDATE tblmalotes SET Lote = 0, edited_by = '$username', edited_at = '$currentTime' WHERE MaloteID = $malote_id";
                $sql_commands[] = $sql;
            }
        }
    }
    
    $_SESSION['pending_commands'] = $sql_commands;
    $_SESSION['pending_action'] = 'remove';
    $_SESSION['pending_loteid'] = $loteid;
}

// Confirmar e executar remoção de malotes
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['confirm_remove'])) {
    if (isset($_SESSION['pending_commands']) && $_SESSION['pending_action'] == 'remove') {
        $username = $_SESSION['username'] ?? 'Unknown User';
        
        foreach ($_SESSION['pending_commands'] as $sql) {
            mysqli_query($link, $sql);
        }
        
        unset($_SESSION['pending_commands']);
        unset($_SESSION['pending_action']);
        $loteid = $_SESSION['pending_loteid'];
        unset($_SESSION['pending_loteid']);
        
        $_SESSION['mensagem'] = "Malotes removidos com sucesso!";
        header("Location: tableteditarlote2.php?loteid=$loteid");
        exit;
    }
}

// Cancelar remoção de malotes
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['cancel_remove'])) {
    unset($_SESSION['pending_commands']);
    unset($_SESSION['pending_action']);
    unset($_SESSION['pending_loteid']);
    $loteid = $_GET['loteid'];
    header("Location: tableteditarlote2.php?loteid=$loteid");
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'tabletheader.php'; ?>
    <style>
        body {
            padding-top: 60px;
            background-color: #f5f5f5;
        }

        .fixed-menu {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 60px;
            z-index: 1000;
        }

        .container-fluid {
            padding: 15px;
        }

        .tables-container {
            display: flex;
            gap: 15px;
        }

        .table-wrapper {
            flex: 1;
            background: #fff;
            padding: 15px;
            border-radius: 8px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.05);
            display: flex;
            flex-direction: column;
        }

        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .table-container {
            overflow-y: auto;
            flex-grow: 1;
        }

        .table th {
            position: sticky;
            top: 0;
            background-color: #f8f9fa;
            z-index: 10;
        }

        .quantity-control {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .quantity-btn {
            width: 24px;
            height: 24px;
            border: none;
            border-radius: 50%;
            font-size: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .minus-btn {
            background-color: #dc3545;
            color: white;
        }

        .plus-btn {
            background-color: #28a745;
            color: white;
        }

        .quantity-input {
            width: 40px;
            text-align: center;
        }

        .item-count {
            font-weight: bold;
            margin-right: 8px;
        }

        .carga-info {
            font-style: italic;
            color: #666;
        }

        .partsize, .travsize {
            display: block;
        }
        .sql-preview {
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            padding: 15px;
            margin-bottom: 15px;
            max-height: 300px;
            overflow-y: auto;
        }
        .sql-command {
            font-family: monospace;
            padding: 5px;
            margin-bottom: 5px;
            background-color: #fff;
            border-left: 3px solid #0d6efd;
        }
        .confirmation-buttons {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
    </style>
</head>
<body>
<div class="fixed-menu">
    <?php include 'tabletmenu.php'; ?>
</div>
<div class="container-fluid">
    <?php if (isset($_SESSION['mensagem'])): ?>
        <div class="alert alert-success"><?php echo $_SESSION['mensagem']; unset($_SESSION['mensagem']); ?></div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['pending_commands'])): ?>
        <div class="card mb-4">
            <div class="card-header">
                <h5>Confirmação de <?php echo ($_SESSION['pending_action'] == 'add') ? 'Adição' : 'Remoção'; ?> de Malotes</h5>
            </div>
            <div class="card-body">
                <p>Os seguintes comandos serão executados:</p>
                <div class="sql-preview">
                    <?php foreach ($_SESSION['pending_commands'] as $cmd): ?>
                        <div class="sql-command"><?php echo htmlspecialchars($cmd); ?></div>
                    <?php endforeach; ?>
                </div>
                <div class="confirmation-buttons">
                    <form method="POST">
                        <button type="submit" name="<?php echo ($_SESSION['pending_action'] == 'add') ? 'confirm_add' : 'confirm_remove'; ?>" 
                                class="btn btn-success">
                            <i class="bi bi-check-circle me-2"></i>Confirmar e Executar
                        </button>
                        <button type="submit" name="<?php echo ($_SESSION['pending_action'] == 'add') ? 'cancel_add' : 'cancel_remove'; ?>" 
                                class="btn btn-danger">
                            <i class="bi bi-x-circle me-2"></i>Cancelar
                        </button>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
    <div class="tables-container">
        <!-- Adicionar -->
        <div class="table-wrapper">
            <div class="table-header">
                <h5>Malotes Disponíveis</h5>
            </div>
            <form method="POST" action="tableteditarlote2.php?loteid=<?php echo $loteid; ?>">
                <div class="table-container">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>Item</th>
                            <th>Quantidade</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php
                        $sql = "SELECT COALESCE(c.Carga, 'Sem Carga') AS Carga, m.Partsize, m.Travsize, COUNT(*) AS total, GROUP_CONCAT(m.MaloteID) AS ids
                                FROM tblmalotes m
                                LEFT JOIN tblcargas c ON m.Carga = c.CargasID
                                WHERE (m.Lote = 0 OR m.Lote IS NULL) AND m.Estado = 3
                                GROUP BY m.Carga, m.Partsize, m.Travsize";
                        $result = mysqli_query($link, $sql);
                        while ($row = mysqli_fetch_assoc($result)) {
                            $grupo = $row['Partsize'] . '_' . $row['Travsize'] . '_' . $row['Carga'];
                        ?>
                            <tr>
                                <td>
                                    <span class="item-count"><?php echo $row['total']; ?></span>
                                    <span class="carga-info"><?php echo $row['Carga']; ?></span>
                                    <div><span class="partsize"><?php echo $row['Partsize']; ?></span><span class="travsize"><?php echo $row['Travsize']; ?></span></div>
                                </td>
                                <td>
                                    <div class="quantity-control">
                                        <button type="button" class="quantity-btn minus-btn">-</button>
                                        <input type="number" class="quantity-input" name="quantidade_<?php echo $grupo; ?>" value="0" min="0" max="<?php echo $row['total']; ?>" readonly>
                                        <button type="button" class="quantity-btn plus-btn">+</button>
                                        <input type="hidden" name="ids_<?php echo $grupo; ?>" value="<?php echo $row['ids']; ?>">
                                    </div>
                                </td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                </div>
                <button type="submit" name="preview_add" class="btn btn-primary w-100 mt-2">
                    <i class="bi bi-eye me-2"></i>Pré-visualizar Adição
                </button>
            </form>
        </div>

        <!-- Remover -->
        <div class="table-wrapper">
            <div class="table-header">
                <h5>Malotes no Lote <?php echo htmlspecialchars($lote_info['Lote'] . '/' . $lote_info['Estufa']); ?> (<?php echo $malotes_count; ?>)</h5>
            </div>
            <form method="POST" action="tableteditarlote2.php?loteid=<?php echo $loteid; ?>">
                <div class="table-container">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>Item</th>
                            <th>Quantidade</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php
                        $sql = "SELECT COALESCE(c.Carga, 'Sem Carga') AS Carga, m.Partsize, m.Travsize, COUNT(*) AS total, GROUP_CONCAT(m.MaloteID) AS ids
                                FROM tblmalotes m
                                LEFT JOIN tblcargas c ON m.Carga = c.CargasID
                                WHERE m.Lote = ? AND m.Estado != 0
                                GROUP BY m.Carga, m.Partsize, m.Travsize";
                        if ($stmt = mysqli_prepare($link, $sql)) {
                            mysqli_stmt_bind_param($stmt, "i", $loteid);
                            mysqli_stmt_execute($stmt);
                            $result = mysqli_stmt_get_result($stmt);
                            while ($row = mysqli_fetch_assoc($result)) {
                                $grupo = $row['Partsize'] . '_' . $row['Travsize'] . '_' . $row['Carga'];
                        ?>
                            <tr>
                                <td>
                                    <span class="item-count"><?php echo $row['total']; ?></span>
                                    <span class="carga-info"><?php echo $row['Carga']; ?></span>
                                    <div><span class="partsize"><?php echo $row['Partsize']; ?></span><span class="travsize"><?php echo $row['Travsize']; ?></span></div>
                                </td>
                                <td>
                                    <div class="quantity-control">
                                        <button type="button" class="quantity-btn minus-btn">-</button>
                                        <input type="number" class="quantity-input" name="quantidade_remover_<?php echo $grupo; ?>" value="0" min="0" max="<?php echo $row['total']; ?>" readonly>
                                        <button type="button" class="quantity-btn plus-btn">+</button>
                                        <input type="hidden" name="ids_remover_<?php echo $grupo; ?>" value="<?php echo $row['ids']; ?>">
                                    </div>
                                </td>
                            </tr>
                        <?php
                            }
                            mysqli_stmt_close($stmt);
                        }
                        ?>
                        </tbody>
                    </table>
                </div>
                <button type="submit" name="preview_remove" class="btn btn-danger w-100 mt-2">
                    <i class="bi bi-eye me-2"></i>Pré-visualizar Remoção
                </button>
            </form>
        </div>
    </div>
</div>

<script>
    document.querySelectorAll('.quantity-control').forEach(control => {
        const minusBtn = control.querySelector('.minus-btn');
        const plusBtn = control.querySelector('.plus-btn');
        const input = control.querySelector('input[type="number"]');
        const max = parseInt(input.max);

        const updateButtons = () => {
            const value = parseInt(input.value);
            minusBtn.disabled = value <= 0;
            plusBtn.disabled = value >= max;
        };

        minusBtn.addEventListener('click', () => {
            let value = parseInt(input.value);
            if (value > 0) input.value = value - 1;
            updateButtons();
        });

        plusBtn.addEventListener('click', () => {
            let value = parseInt(input.value);
            if (value < max) input.value = value + 1;
            updateButtons();
        });

        updateButtons();
    });
</script>
</body>
</html>