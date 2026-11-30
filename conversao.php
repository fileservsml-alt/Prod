<?php
require_once 'config.php';
checkAuth();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_POST['action'] === 'create') {

        $stmt = $link->prepare("INSERT INTO tblconversao 
            (DataInicio, Madeira, Serrim, Estilha, Casca)
            VALUES (?, ?, ?, ?, ?)");

        $stmt->bind_param(
            "sdddd",
            $_POST['DataInicio'],
            $_POST['Madeira'],
            $_POST['Serrim'],
            $_POST['Estilha'],
            $_POST['Casca']
        );

        $stmt->execute();
    }
}

$result = $link->query("SELECT * FROM tblconversao ORDER BY DataInicio DESC");
?>

<!DOCTYPE html>
<html>
<head>
    <title>Fatores de Conversão</title>
    <?php include 'header.php'; ?>
</head>
<body>
<?php include 'menu.php'; ?>

<div class="container">

    <h3>Fatores de Conversão</h3>

    <!-- FORM -->
    <form method="POST" class="row g-2 mb-4">
        <input type="hidden" name="action" value="create">

        <div class="col-md-2">
            <input type="date" name="DataInicio" class="form-control" required>
        </div>

        <div class="col-md-2">
            <input type="number" step="0.01" name="Madeira" placeholder="Madeira" class="form-control" required>
        </div>

        <div class="col-md-2">
            <input type="number" step="0.01" name="Serrim" placeholder="Serrim" class="form-control" required>
        </div>

        <div class="col-md-2">
            <input type="number" step="0.01" name="Estilha" placeholder="Estilha" class="form-control" required>
        </div>

        <div class="col-md-2">
            <input type="number" step="0.01" name="Casca" placeholder="Casca" class="form-control" required>
        </div>

        <div class="col-md-2">
            <button class="btn btn-success w-100">Guardar</button>
        </div>
    </form>

    <!-- TABELA -->
    <table class="table table-bordered">
        <thead>
            <tr>
                <th>Data Início</th>
                <th>Madeira</th>
                <th>Serrim</th>
                <th>Estilha</th>
                <th>Casca</th>
            </tr>
        </thead>
        <tbody>
        <?php while($row = $result->fetch_assoc()): ?>
            <tr>
                <td><?= $row['DataInicio'] ?></td>
                <td><?= $row['Madeira'] ?></td>
                <td><?= $row['Serrim'] ?></td>
                <td><?= $row['Estilha'] ?></td>
                <td><?= $row['Casca'] ?></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>

</div>
</body>
</html>