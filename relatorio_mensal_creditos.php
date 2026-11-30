<?php
require_once 'config.php';
checkAuth();

error_reporting(E_ALL);
ini_set('display_errors', 1);

$ano = $_GET['ano'] ?? 'todos';

function getDados($link, $ano) {

    $sql = "
        SELECT
            YEAR(DataMovimento) AS ano,
            MONTH(DataMovimento) AS mes,
            Certificacao,
            Tipo,

            SUM(MadeiraCert) AS madeira_cert,
            SUM(SerrimCert)  AS serrim_cert,
            SUM(EstilhaCert) AS estilha_cert,
            SUM(CascaCert)   AS casca_cert,

            SUM(MadeiraCont) AS madeira_cont,
            SUM(SerrimCont)  AS serrim_cont,
            SUM(EstilhaCont) AS estilha_cont,
            SUM(CascaCont)   AS casca_cont

        FROM tblmovimentos_credito
        WHERE 1=1
    ";

    if ($ano !== 'todos') {
        $sql .= " AND YEAR(DataMovimento) = ?";
    }

    $sql .= "
        GROUP BY ano, mes, Certificacao, Tipo
        ORDER BY ano, mes
    ";

    $stmt = $link->prepare($sql);

    if ($ano !== 'todos') {
        $stmt->bind_param("i", $ano);
    }

    $stmt->execute();
    $res = $stmt->get_result();

    $dados = [];

    while ($r = $res->fetch_assoc()) {

        $cert = $r['Certificacao'];
        $ano  = $r['ano'];
        $mes  = $r['mes'];
        $tipo = $r['Tipo'];

        $map = [
            'Madeira' => ['cert' => $r['madeira_cert'], 'cont' => $r['madeira_cont']],
            'Serrim'  => ['cert' => $r['serrim_cert'],  'cont' => $r['serrim_cont']],
            'Estilha' => ['cert' => $r['estilha_cert'], 'cont' => $r['estilha_cont']],
            'Casca'   => ['cert' => $r['casca_cert'],   'cont' => $r['casca_cont']],
        ];

        foreach ($map as $produto => $val) {

            $dados[$cert][$produto][$ano][$mes]['CERTIFICADO'][$tipo] =
                ($dados[$cert][$produto][$ano][$mes]['CERTIFICADO'][$tipo] ?? 0)
                + floatval($val['cert']);

            $dados[$cert][$produto][$ano][$mes]['CONTROLADO'][$tipo] =
                ($dados[$cert][$produto][$ano][$mes]['CONTROLADO'][$tipo] ?? 0)
                + floatval($val['cont']);
        }
    }

    return $dados;
}

$dados = getDados($link, $ano);

$produtos = ['Madeira','Serrim','Estilha','Casca'];

$certs = [
    2 => 'FSC',
    3 => 'PEFC'
];
?>

<!DOCTYPE html>
<html lang="pt">
<head>
<?php include 'header.php'; ?>
<meta charset="UTF-8">
<title>Relatório Créditos</title>

<style>
.box { background:var(--superficie); padding:10px; margin:10px 0; border-radius:10px; }
th,td { font-size:11px; text-align:right; }
th:first-child, td:first-child { text-align:left; }
.entrada { color:green; }
.saida { color:red; }
.saldo-pos { color:green; font-weight:bold; }
.saldo-neg { color:red; font-weight:bold; }
</style>
</head>

<body>
<?php include "menu.php"; ?>

<div class="container-fluid">

<h3>Relatório Créditos / Débitos</h3>

<form method="GET">
<select name="ano" onchange="this.form.submit()">
<option value="todos">Todos</option>
<?php for($i=2020;$i<=2028;$i++): ?>
<option value="<?= $i ?>" <?= $ano==$i?'selected':'' ?>><?= $i ?></option>
<?php endfor; ?>
</select>
</form>

<?php foreach ($certs as $certID => $certNome): ?>

<h2><?= $certNome ?></h2>

<?php foreach ($produtos as $p): ?>

<div class="box">

<h4><?= $p ?></h4>

<table border="1" width="100%">
<tr>
<th>Mês</th>
<?php for($m=1;$m<=12;$m++): ?>
<th><?= $m ?></th>
<?php endfor; ?>
<th>Total</th>
</tr>

<tr>
<th>Entradas Cert</th>
<?php
$total = 0;
for($m=1;$m<=12;$m++):
    $v = 0;
    for($a=2020;$a<=2028;$a++){
        $v += $dados[$certID][$p][$a][$m]['CERTIFICADO']['ENTRADA'] ?? 0;
    }
    $total += $v;
?>
<td class="entrada"><?= number_format($v,3,',','.') ?></td>
<?php endfor; ?>
<td class="entrada"><?= number_format($total,3,',','.') ?></td>
</tr>

<tr>
<th>Consumos Cert</th>
<?php
$total = 0;
for($m=1;$m<=12;$m++):
    $v = 0;
    for($a=2020;$a<=2028;$a++){
        $v += $dados[$certID][$p][$a][$m]['CERTIFICADO']['CONSUMO'] ?? 0;
    }
    $total += $v;
?>
<td class="saida"><?= number_format($v,3,',','.') ?></td>
<?php endfor; ?>
<td class="saida"><?= number_format($total,3,',','.') ?></td>
</tr>

<tr>
<th>Saldo</th>
<?php
$total = 0;
for($m=1;$m<=12;$m++):
    $e=0;$c=0;
    for($a=2020;$a<=2028;$a++){
        $e += $dados[$certID][$p][$a][$m]['CERTIFICADO']['ENTRADA'] ?? 0;
        $c += $dados[$certID][$p][$a][$m]['CERTIFICADO']['CONSUMO'] ?? 0;
    }
    $s=$e-$c;
    $total+=$s;
?>
<td class="<?= $s>=0?'saldo-pos':'saldo-neg' ?>">
<?= number_format($s,3,',','.') ?>
</td>
<?php endfor; ?>
<td class="<?= $total>=0?'saldo-pos':'saldo-neg' ?>">
<?= number_format($total,3,',','.') ?>
</td>
</tr>

</table>

</div>

<?php endforeach; ?>
<?php endforeach; ?>

</div>

</body>
</html>