<?php
require_once "config.php";
checkAuth();

if (!isset($_GET['loteid']) || $_GET['loteid'] === '' || !ctype_digit((string)$_GET['loteid'])) {
    $_SESSION['mensagem'] = "Não existe nenhum lote em aberto.";
    header("Location: tabletcriarlote.php");
    exit;
}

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

// Adicionar malotes
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['addtolote'])) {
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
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
                $sql = "UPDATE tblmalotes SET Lote = ?, edited_by = ?, edited_at = ? WHERE MaloteID = ?";
                $stmt = mysqli_prepare($link, $sql);
                mysqli_stmt_bind_param($stmt, "issi", $loteid, $username, $currentTime, $malote_id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        }
    }

    header("Location: tableteditarlote.php?loteid=$loteid");
    exit;
}

// Remover malotes
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['removelote'])) {
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');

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
                $sql = "UPDATE tblmalotes SET Lote = NULL, edited_by = ?, edited_at = ? WHERE MaloteID = ?";
                $stmt = mysqli_prepare($link, $sql);
                mysqli_stmt_bind_param($stmt, "ssi", $username, $currentTime, $malote_id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            }
    }

    header("Location: tableteditarlote.php?loteid=$loteid");
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'tabletheader.php'; ?>
    <title>Tratamento HT</title>
    <style>
        .container-fluid { padding: 0.7rem 1rem; max-width: 1400px; }

        .tables-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.7rem;
            align-items: start;
        }
        @media (max-width: 760px) { .tables-container { grid-template-columns: 1fr; } }

        .table-wrapper {
            background: #fff;
            padding: 0.7rem;
            border-radius: 0.8rem;
            box-shadow: 0 1px 4px rgba(0,0,0,0.08);
        }
        .table-header { margin-bottom: 0.4rem; }
        .table-header h5 { font-size: 1.1rem; font-weight: 600; margin: 0; }

        /* o botão de gravar fica sempre à vista, sem ter de ir ao fim da lista */
        .acao-fixa {
            position: sticky;
            bottom: 0;
            margin: 0 -0.7rem -0.7rem;
            padding: 0.6rem 0.7rem 0.7rem;
            background: linear-gradient(to bottom, rgba(255,255,255,0), #fff 25%);
            border-radius: 0 0 0.8rem 0.8rem;
        }

        .quantity-control { display: flex; align-items: center; gap: 6px; }
        .quantity-btn {
            width: max(42px, 2.9rem);
            height: max(42px, 2.9rem);
            border: none;
            border-radius: 50%;
            font-size: 1.5rem;
            line-height: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            touch-action: manipulation;
        }
        .quantity-btn:disabled { opacity: 0.35; }
        .minus-btn { background-color: #dc3545; color: white; }
        .plus-btn  { background-color: #28a745; color: white; }
        .quantity-input {
            width: 3.6rem;
            height: max(42px, 2.9rem);
            text-align: center;
            font-size: 1.2rem;
            font-weight: 600;
            border: 2px solid #dee2e6;
            border-radius: 0.6rem;
            background: #f8f9fa;
        }
        .btn-todos { min-height: max(42px, 2.9rem); }

        .item-count { font-weight: bold; margin-right: 6px; font-size: 1.05rem; }
        .carga-info { font-style: italic; color: #666; }
        .partsize, .travsize { display: block; font-size: 0.95rem; }
    </style>
</head>
<body>
<?php include 'tabletmenu.php'; ?>
<div class="container-fluid">
    <?php if (isset($_SESSION['mensagem'])): ?>
        <div class="alert alert-success"><?php echo $_SESSION['mensagem']; unset($_SESSION['mensagem']); ?></div>
    <?php endif; ?>
    <div class="tables-container">
        <!-- Adicionar -->
        <div class="table-wrapper">
            <div class="table-header">
                <h5>Malotes Disponíveis</h5>
            </div>
            <form method="POST" action="tableteditarlote.php?loteid=<?php echo $loteid; ?>">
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
                                GROUP BY m.Carga, m.Partsize, m.Travsize
                                ORDER BY m.Part_length, m.Part_width, m.Part_thick, m.Part_qual, m.Part_num";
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
                                        <button type="button" class="quantity-btn minus-btn" aria-label="Menos um">&minus;</button>
                                        <input type="number" class="quantity-input" name="quantidade_<?php echo $grupo; ?>" value="0" min="0" max="<?php echo $row['total']; ?>" readonly>
                                        <button type="button" class="quantity-btn plus-btn" aria-label="Mais um">+</button>
                                        <button type="button" class="btn btn-outline-primary btn-todos">Todos</button>
                                        <input type="hidden" name="ids_<?php echo $grupo; ?>" value="<?php echo $row['ids']; ?>">
                                    </div>
                                </td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                </div>
                <div class="acao-fixa">
                    <button type="submit" name="addtolote" class="btn btn-primary btn-lg w-100 btn-acao" data-rotulo="Adicionar ao lote" disabled>
                        <i class="bi bi-save"></i> <span class="rotulo">Adicionar ao lote</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Remover -->
        <div class="table-wrapper">
            <div class="table-header">
                <h5>Malotes no Lote <?php echo htmlspecialchars($lote_info['Lote'] . '/' . $lote_info['Estufa']); ?> (<?php echo $malotes_count; ?>)</h5>
            </div>
            <form method="POST" action="tableteditarlote.php?loteid=<?php echo $loteid; ?>">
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
                                GROUP BY m.Carga, m.Partsize, m.Travsize
                                ORDER BY m.Part_length, m.Part_width, m.Part_thick, m.Part_qual, m.Part_num";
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
                                        <button type="button" class="quantity-btn minus-btn" aria-label="Menos um">&minus;</button>
                                        <input type="number" class="quantity-input" name="quantidade_remover_<?php echo $grupo; ?>" value="0" min="0" max="<?php echo $row['total']; ?>" readonly>
                                        <button type="button" class="quantity-btn plus-btn" aria-label="Mais um">+</button>
                                        <button type="button" class="btn btn-outline-primary btn-todos">Todos</button>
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
                <div class="acao-fixa">
                    <button type="submit" name="removelote" class="btn btn-danger btn-lg w-100 btn-acao" data-rotulo="Remover do lote" disabled>
                        <i class="bi bi-trash"></i> <span class="rotulo">Remover do lote</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    // Atualiza o botão de gravar do formulário com o total selecionado (e só o ativa com pelo menos um)
    function atualizarTotal(form) {
        var total = 0;
        form.querySelectorAll('.quantity-input').forEach(function (i) { total += parseInt(i.value) || 0; });
        var btn = form.querySelector('.btn-acao');
        btn.disabled = total === 0;
        btn.querySelector('.rotulo').textContent = btn.dataset.rotulo + (total > 0 ? ' (' + total + ')' : '');
    }

    document.querySelectorAll('.quantity-control').forEach(control => {
        const minusBtn = control.querySelector('.minus-btn');
        const plusBtn = control.querySelector('.plus-btn');
        const todosBtn = control.querySelector('.btn-todos');
        const input = control.querySelector('input[type="number"]');
        const max = parseInt(input.max);
        const form = control.closest('form');

        const updateButtons = () => {
            const value = parseInt(input.value);
            minusBtn.disabled = value <= 0;
            plusBtn.disabled = value >= max;
            todosBtn.textContent = value >= max ? 'Nenhum' : 'Todos';
            atualizarTotal(form);
        };
        const mudar = passo => {
            const v = Math.min(max, Math.max(0, parseInt(input.value) + passo));
            input.value = v;
            updateButtons();
        };

        // Manter o dedo no + ou no − repete (as quantidades podem ser grandes)
        function repetir(btn, passo) {
            let espera = null, ciclo = null;
            const parar = () => { clearTimeout(espera); clearInterval(ciclo); espera = ciclo = null; };
            btn.addEventListener('pointerdown', e => {
                if (btn.disabled) return;
                e.preventDefault();
                mudar(passo);
                espera = setTimeout(() => { ciclo = setInterval(() => { mudar(passo); if (btn.disabled) parar(); }, 90); }, 400);
            });
            ['pointerup', 'pointerleave', 'pointercancel'].forEach(ev => btn.addEventListener(ev, parar));
            btn.addEventListener('contextmenu', e => e.preventDefault());
            // o rato/toque já foi tratado acima; o clique "real" só interessa ao teclado (detail = 0)
            btn.addEventListener('click', e => { if (e.detail === 0) mudar(passo); });
        }
        repetir(minusBtn, -1);
        repetir(plusBtn, +1);

        todosBtn.addEventListener('click', () => {
            input.value = parseInt(input.value) >= max ? 0 : max;
            updateButtons();
        });

        updateButtons();
    });
</script>
</body>
</html>
