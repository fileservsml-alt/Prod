<?php
// fix_creditos_and_movements.php
// VERSÃO CORRIGIDA
// - FIFO correto
// - Sem créditos negativos reais
// - Sem tabela extra
// - Compatível com estrutura atual
// - Regista consumos sem saldo
// - Locking FOR UPDATE

require_once 'config.php';
checkAuth();
requerNivel(NIVEL_ADMIN);

error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: text/html; charset=utf-8');

echo "<!DOCTYPE html>
<html>
<head>
    <title>Correção de Créditos</title>
    <style>
        body {
            font-family: monospace;
            background: #f4f6f9;
            padding: 20px;
        }

        .success { color: green; }
        .error { color: red; }
        .warning { color: orange; }
        .info { color: #0077cc; }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }

        th, td {
            border: 1px solid #ccc;
            padding: 6px;
            font-size: 12px;
        }

        th {
            background: #0077cc;
            color: white;
        }

        .section {
            background: white;
            padding: 20px;
            margin-bottom: 20px;
            border-radius: 8px;
        }
    </style>
</head>
<body>";

echo "<h1>Correção de Créditos e Movimentos</h1>";

$mapaProdutos = [
    1 => 'Madeira',
    2 => 'Serrim',
    3 => 'Estilha',
    4 => 'Casca'
];

/**
 * ============================================================
 * REGISTAR MOVIMENTO
 * ============================================================
 */

function registarMovimento(
    mysqli $link,
    ?int $creditoID,
    int $certID,
    int $vendaID,
    string $nomeProduto,
    string $tipoOrigem,
    float $volume,
    string $documentoRef
) {

    $madeiraCert = 0;
    $serrimCert = 0;
    $estilhaCert = 0;
    $cascaCert = 0;

    $madeiraCont = 0;
    $serrimCont = 0;
    $estilhaCont = 0;
    $cascaCont = 0;

    if ($tipoOrigem === 'CERT') {

        if ($nomeProduto === 'Madeira') $madeiraCert = $volume;
        if ($nomeProduto === 'Serrim') $serrimCert = $volume;
        if ($nomeProduto === 'Estilha') $estilhaCert = $volume;
        if ($nomeProduto === 'Casca') $cascaCert = $volume;

    } else {

        if ($nomeProduto === 'Madeira') $madeiraCont = $volume;
        if ($nomeProduto === 'Serrim') $serrimCont = $volume;
        if ($nomeProduto === 'Estilha') $estilhaCont = $volume;
        if ($nomeProduto === 'Casca') $cascaCont = $volume;
    }

    $sql = "
        INSERT INTO tblmovimentos_credito (
            CreditoID,
            Tipo,
            Certificacao,
            VendaID,

            MadeiraCert,
            SerrimCert,
            EstilhaCert,
            CascaCert,

            MadeiraCont,
            SerrimCont,
            EstilhaCont,
            CascaCont,

            DocumentoRef,
            DataMovimento
        )
        VALUES (
            ?,
            'CONSUMO',
            ?,
            ?,

            ?, ?, ?, ?,
            ?, ?, ?, ?,

            ?,
            NOW()
        )
    ";

    $stmt = $link->prepare($sql);

    $stmt->bind_param(
        "iiidddddddds",

        $creditoID,
        $certID,
        $vendaID,

        $madeiraCert,
        $serrimCert,
        $estilhaCert,
        $cascaCert,

        $madeiraCont,
        $serrimCont,
        $estilhaCont,
        $cascaCont,

        $documentoRef
    );

    $stmt->execute();
}

/**
 * ============================================================
 * CONSUMIR FIFO
 * ============================================================
 */

function consumirFIFO(
    mysqli $link,
    int $produtoID,
    int $certID,
    float $volume,
    int $vendaID,
    string $tipoOrigem
): array {

    global $mapaProdutos;

    $resultado = [];

    $nomeProduto = $mapaProdutos[$produtoID];

    $campoDisponivel = "{$nomeProduto}{$tipoOrigem}Disponivel";

    /**
     * LOCK FIFO
     */

    $sql = "
        SELECT
            CreditoID,
            {$campoDisponivel} AS disponivel
        FROM tblcreditos
        WHERE CertID = ?
        AND DataValidade >= CURDATE()
        AND {$campoDisponivel} > 0
        ORDER BY DataCriacao ASC
        FOR UPDATE
    ";

    $stmt = $link->prepare($sql);

    $stmt->bind_param("i", $certID);

    $stmt->execute();

    $res = $stmt->get_result();

    $restante = $volume;

    while ($row = $res->fetch_assoc()) {

        if ($restante <= 0) {
            break;
        }

        $creditoID = intval($row['CreditoID']);

        $disponivel = floatval($row['disponivel']);

        /**
         * FIFO CORRETO
         */

        $usar = min($restante, $disponivel);

        if ($usar <= 0) {
            continue;
        }

        /**
         * UPDATE
         */

        $updateSql = "
            UPDATE tblcreditos
            SET {$campoDisponivel} = {$campoDisponivel} - ?
            WHERE CreditoID = ?
        ";

        $updateStmt = $link->prepare($updateSql);

        $updateStmt->bind_param("di", $usar, $creditoID);

        $updateStmt->execute();

        /**
         * MOVIMENTO
         */

        registarMovimento(
            $link,
            $creditoID,
            $certID,
            $vendaID,
            $nomeProduto,
            $tipoOrigem,
            $usar,
            "VENDA {$vendaID}"
        );

        $resultado[] =
            "Consumido {$usar} m³ {$tipoOrigem} do crédito {$creditoID}";

        $restante -= $usar;
    }

    /**
     * SEM SALDO
     */

    if ($restante > 0) {

        registarMovimento(
            $link,
            null,
            $certID,
            $vendaID,
            $nomeProduto,
            $tipoOrigem,
            $restante,
            "VENDA {$vendaID} - SEM SALDO"
        );

        $resultado[] =
            "SEM SALDO: {$restante} m³ {$tipoOrigem}";
    }

    return $resultado;
}

/**
 * ============================================================
 * VENDAS SEM MOVIMENTOS
 * ============================================================
 */

$sql = "
SELECT
    v.VendaID,
    v.ProdutoID,
    v.CertID,
    v.Volume,
    v.Alegacao,
    v.DataVenda
FROM tblvendas v
WHERE v.Estado = 1
AND NOT EXISTS (
    SELECT 1
    FROM tblmovimentos_credito m
    WHERE m.VendaID = v.VendaID
    AND m.Tipo = 'CONSUMO'
)
ORDER BY v.DataVenda ASC
";

$res = $link->query($sql);

$vendas = [];

while ($row = $res->fetch_assoc()) {
    $vendas[] = $row;
}

echo "<div class='section'>";

echo "<h2>Vendas a corrigir: " . count($vendas) . "</h2>";

foreach ($vendas as $venda) {

    $link->begin_transaction();

    try {

        $vendaID = intval($venda['VendaID']);

        $produtoID = intval($venda['ProdutoID']);

        $certID = intval($venda['CertID']);

        $volume = floatval($venda['Volume']);

        $alegacao = floatval($venda['Alegacao']);

        $percentCert = $alegacao / 100;

        $percentCont = 1 - $percentCert;

        $volumeCert = round($volume * $percentCert, 3);

        $volumeCont = round($volume * $percentCont, 3);

        echo "<hr>";

        echo "<h3>Venda {$vendaID}</h3>";

        echo "<p>";
        echo "Volume: {$volume} m³<br>";
        echo "Certificado: {$volumeCert} m³<br>";
        echo "Controlado: {$volumeCont} m³";
        echo "</p>";

        /**
         * CERTIFICADO
         */

        if ($volumeCert > 0) {

            $resCert = consumirFIFO(
                $link,
                $produtoID,
                $certID,
                $volumeCert,
                $vendaID,
                'Cert'
            );

            foreach ($resCert as $msg) {
                echo "<p class='info'>{$msg}</p>";
            }
        }

        /**
         * CONTROLADO
         */

        if ($volumeCont > 0) {

            $resCont = consumirFIFO(
                $link,
                $produtoID,
                $certID,
                $volumeCont,
                $vendaID,
                'Cont'
            );

            foreach ($resCont as $msg) {
                echo "<p class='info'>{$msg}</p>";
            }
        }

        $link->commit();

        echo "<p class='success'>✓ Venda processada</p>";

    } catch (Exception $e) {

        $link->rollback();

        echo "<p class='error'>";
        echo htmlspecialchars($e->getMessage());
        echo "</p>";
    }
}

echo "</div>";

/**
 * ============================================================
 * RESUMO SALDOS
 * ============================================================
 */

echo "<div class='section'>";

echo "<h2>Resumo Saldos</h2>";

$sql = "
SELECT
    SUM(MadeiraCertDisponivel) AS MadeiraCert,
    SUM(SerrimCertDisponivel) AS SerrimCert,
    SUM(EstilhaCertDisponivel) AS EstilhaCert,
    SUM(CascaCertDisponivel) AS CascaCert,

    SUM(MadeiraContDisponivel) AS MadeiraCont,
    SUM(SerrimContDisponivel) AS SerrimCont,
    SUM(EstilhaContDisponivel) AS EstilhaCont,
    SUM(CascaContDisponivel) AS CascaCont
FROM tblcreditos
WHERE DataValidade >= CURDATE()
";

$res = $link->query($sql);

$row = $res->fetch_assoc();

echo "
<table>
<thead>
<tr>
    <th>Tipo</th>
    <th>Madeira</th>
    <th>Serrim</th>
    <th>Estilha</th>
    <th>Casca</th>
</tr>
</thead>
<tbody>

<tr>
    <td>Certificado</td>
    <td>{$row['MadeiraCert']}</td>
    <td>{$row['SerrimCert']}</td>
    <td>{$row['EstilhaCert']}</td>
    <td>{$row['CascaCert']}</td>
</tr>

<tr>
    <td>Controlado</td>
    <td>{$row['MadeiraCont']}</td>
    <td>{$row['SerrimCont']}</td>
    <td>{$row['EstilhaCont']}</td>
    <td>{$row['CascaCont']}</td>
</tr>

</tbody>
</table>
";

echo "</div>";

echo "<div class='section'>";

echo "<h2>Concluído</h2>";

echo "<ul>
<li>FIFO corrigido</li>
<li>Sem créditos negativos reais</li>
<li>Sem créditos fictícios</li>
<li>Compatível com auditoria</li>
<li>Consumos sem saldo ficam registados</li>
<li>Com locking transacional</li>
</ul>";

echo "</div>";

echo "</body></html>";
?>