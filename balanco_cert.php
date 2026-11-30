<?php
require_once 'config.php';
checkAuth();

// ============================================================================
// BALANÇO DE CERTIFICAÇÃO — equivalente à folha "Balanço" do Excel (ROLARIA)
//
// Para um intervalo de datas, por certificação (FSC, PEFC), produto
// (Madeira, Estilha, Serrim, Casca) e alegação (Certificada, Controlada):
//
//   Transporte  = existências à data inicial (fim do dia anterior)
//   Créditos    = entradas no intervalo
//   Vendas      = saídas por venda no intervalo (líquidas de devoluções)
//   Caducidade  = créditos que caducaram no intervalo
//   Existências = existências à data final = Transporte + Créditos - Vendas - Caducidade
//
// Fonte: tblmovimentos_credito (razão de movimentos), com as datas "de negócio":
//   ENTRADA            -> tblcreditos.DataCriacao   (data do crédito, não a do registo)
//   CONSUMO/DEVOLUCAO  -> tblvendas.DataVenda       (data da venda, não a do registo)
//   EXPIRACAO          -> DataMovimento (o cron grava a DataValidade do crédito)
// Caducidades ainda não processadas pelo cron (crédito já fora de validade mas com saldo)
// entram como EXPIRACAO na data de validade, que é o que o cron vai registar.
// ============================================================================

const CERTIFICACOES = [2 => 'FSC', 3 => 'PEFC'];           // tblcertificacao.CertID
const PRODUTOS      = ['Madeira', 'Estilha', 'Serrim', 'Casca'];
const ALEGACOES     = ['Cert' => 'Certificada', 'Cont' => 'Controlada'];
const LINHAS        = [
    'transporte'  => 'Transporte',
    'creditos'    => 'Créditos',
    'vendas'      => 'Vendas',
    'caducidade'  => 'Caducidade',
    'existencias' => 'Existências',
];

// Colunas de quantidade: MadeiraCert, MadeiraCont, EstilhaCert, ...
function campos() {
    $c = [];
    foreach (PRODUTOS as $p) {
        foreach (ALEGACOES as $sufixo => $_) {
            $c[] = $p . $sufixo;
        }
    }
    return $c;
}

function h($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

function formatarVolume($v) { return number_format((float) $v, 3, ',', '.'); }

function dataValida($texto) {
    $d = DateTime::createFromFormat('Y-m-d', (string) $texto);
    return ($d && $d->format('Y-m-d') === $texto) ? $d : null;
}

// ---------------------------------------------------------------------------
// Razão de movimentos com datas de negócio (+ caducidades por processar)
// ---------------------------------------------------------------------------
function sqlRazao() {
    $certs = implode(',', array_keys(CERTIFICACOES));
    $colsMov  = implode(', ', array_map(fn($c) => "m.$c", campos()));
    $colsDisp = implode(', ', array_map(fn($c) => "c.{$c}Disponivel", campos()));
    $algumDisp = implode(' OR ', array_map(fn($c) => "c.{$c}Disponivel > 0", campos()));

    return "
        SELECT m.Certificacao AS cert, m.Tipo AS tipo,
               DATE(COALESCE(
                    CASE WHEN m.Tipo = 'ENTRADA' THEN cr.DataCriacao
                         WHEN m.Tipo IN ('CONSUMO', 'DEVOLUCAO') THEN v.DataVenda
                    END,
                    m.DataMovimento)) AS dt,
               $colsMov
          FROM tblmovimentos_credito m
          LEFT JOIN tblcreditos cr ON cr.CreditoID = m.CreditoID
          LEFT JOIN tblvendas v    ON v.VendaID = m.VendaID
         WHERE m.Certificacao IN ($certs)
        UNION ALL
        SELECT c.CertID, 'EXPIRACAO', DATE(c.DataValidade), $colsDisp
          FROM tblcreditos c
         WHERE c.CertID IN ($certs)
           AND c.DataValidade < CURDATE()
           AND ($algumDisp)";
}

// Somas por certificação / tipo de movimento, separando o que é anterior ao intervalo ("antes")
// do que está dentro dele ("periodo"). Movimentos posteriores à data final ficam de fora.
// Devolve: $ag[cert][bucket][tipo][campo] = soma
function agregarMovimentos($link, $ini, $fim) {
    $somas = implode(', ', array_map(fn($c) => "COALESCE(SUM($c), 0) AS $c", campos()));
    $sql = "SELECT cert, tipo, IF(dt < ?, 'antes', 'periodo') AS bucket, $somas
              FROM (" . sqlRazao() . ") t
             WHERE dt <= ?
             GROUP BY cert, tipo, bucket";
    $stmt = $link->prepare($sql);
    $stmt->bind_param('ss', $ini, $fim);
    $stmt->execute();
    $res = $stmt->get_result();

    $ag = [];
    while ($r = $res->fetch_assoc()) {
        foreach (campos() as $c) {
            $ag[(int) $r['cert']][$r['bucket']][$r['tipo']][$c] = (float) $r[$c];
        }
    }
    $stmt->close();
    return $ag;
}

const SINAL = ['ENTRADA' => 1, 'DEVOLUCAO' => 1, 'CONSUMO' => -1, 'EXPIRACAO' => -1];

// Balanço de uma certificação: [linha][campo]
function calcularBalanco(array $ag) {
    $b = [];
    foreach (campos() as $c) {
        $g = fn($bucket, $tipo) => $ag[$bucket][$tipo][$c] ?? 0.0;

        $transporte = 0.0;
        foreach (SINAL as $tipo => $sinal) {
            $transporte += $sinal * $g('antes', $tipo);
        }
        $creditos   = $g('periodo', 'ENTRADA');
        $vendas     = $g('periodo', 'CONSUMO') - $g('periodo', 'DEVOLUCAO');   // líquidas de devoluções
        $caducidade = $g('periodo', 'EXPIRACAO');

        $b['transporte'][$c]  = $transporte;
        $b['creditos'][$c]    = $creditos;
        $b['vendas'][$c]      = $vendas;
        $b['caducidade'][$c]  = $caducidade;
        $b['existencias'][$c] = $transporte + $creditos - $vendas - $caducidade;
    }
    return $b;
}

// Tipos de movimento que o balanço não conhece (para avisar, em vez de os ignorar em silêncio)
function tiposDesconhecidos($link) {
    $certs = implode(',', array_keys(CERTIFICACOES));
    $res = $link->query("SELECT DISTINCT Tipo FROM tblmovimentos_credito WHERE Certificacao IN ($certs)");
    $out = [];
    while ($r = $res->fetch_row()) {
        if (!isset(SINAL[$r[0]])) $out[] = $r[0];
    }
    return $out;
}

// Créditos já fora de validade, com saldo, que o cron ainda não processou
function caducidadesPorProcessar($link) {
    $certs = implode(',', array_keys(CERTIFICACOES));
    $algum = implode(' OR ', array_map(fn($c) => "{$c}Disponivel > 0", campos()));
    $res = $link->query("SELECT COUNT(*) FROM tblcreditos
                          WHERE CertID IN ($certs) AND DataValidade < CURDATE() AND ($algum)");
    return (int) $res->fetch_row()[0];
}

// Saldo atual disponível em tblcreditos (créditos ainda válidos), para conferir com o razão
function saldoDisponivel($link, $certID) {
    $somas = implode(', ', array_map(fn($c) => "COALESCE(SUM({$c}Disponivel), 0) AS $c", campos()));
    $stmt = $link->prepare("SELECT $somas FROM tblcreditos WHERE CertID = ? AND DataValidade >= CURDATE()");
    $stmt->bind_param('i', $certID);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return array_map('floatval', $r);
}

// ---------------------------------------------------------------------------
// Parâmetros: por omissão, o último ano de certificação completo (1 out a 30 set)
// ---------------------------------------------------------------------------
$hoje = new DateTime('today');
// O ano de certificação vai de 1 out a 30 set. Ano em que terminou o último ano completo:
$anoFimAnterior = (int) $hoje->format('n') >= 10 ? (int) $hoje->format('Y') : (int) $hoje->format('Y') - 1;

$presets = [
    'Ano de certificação anterior' => [($anoFimAnterior - 1) . '-10-01', $anoFimAnterior . '-09-30'],
    'Ano de certificação atual'    => [$anoFimAnterior . '-10-01', $hoje->format('Y-m-d')],
    'Ano civil anterior'           => [((int) $hoje->format('Y') - 1) . '-01-01', ((int) $hoje->format('Y') - 1) . '-12-31'],
    'Mês anterior'                 => [(new DateTime('first day of last month'))->format('Y-m-d'), (new DateTime('last day of last month'))->format('Y-m-d')],
];
$padrao = reset($presets);

$dIni = dataValida($_GET['data_inicio'] ?? '') ?: dataValida($padrao[0]);
$dFim = dataValida($_GET['data_fim'] ?? '') ?: dataValida($padrao[1]);
$trocadas = false;
if ($dIni > $dFim) {
    [$dIni, $dFim] = [$dFim, $dIni];
    $trocadas = true;
}
$ini = $dIni->format('Y-m-d');
$fim = $dFim->format('Y-m-d');

// ---------------------------------------------------------------------------
// Cálculo
// ---------------------------------------------------------------------------
$ag = agregarMovimentos($link, $ini, $fim);
$balancos = [];
foreach (CERTIFICACOES as $certID => $nome) {
    $balancos[$certID] = calcularBalanco($ag[$certID] ?? []);
}

$porProcessar = caducidadesPorProcessar($link);
$desconhecidos = tiposDesconhecidos($link);

// Conferência com o saldo disponível agora (só faz sentido se o intervalo inclui hoje)
$conferir = ($fim >= $hoje->format('Y-m-d'));
$diferencas = [];
if ($conferir) {
    $hojeStr = $hoje->format('Y-m-d');
    $agHoje = agregarMovimentos($link, $hojeStr, $hojeStr);
    foreach (CERTIFICACOES as $certID => $nome) {
        $saldoRazao = calcularBalanco($agHoje[$certID] ?? [])['existencias'];
        $real = saldoDisponivel($link, $certID);
        foreach (campos() as $c) {
            $d = $saldoRazao[$c] - $real[$c];
            if (abs($d) > 0.001) {
                $diferencas[$nome][$c] = ['razao' => $saldoRazao[$c], 'creditos' => $real[$c], 'dif' => $d];
            }
        }
    }
}

// ---------------------------------------------------------------------------
// Exportar CSV (abre bem no Excel PT: separador ";" e vírgula decimal)
// ---------------------------------------------------------------------------
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="balanco_certificacao_' . $ini . '_' . $fim . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    $num = fn($v) => str_replace('.', ',', sprintf('%.3f', $v));
    fputcsv($out, ['Balanço de Certificação', 'De', $dIni->format('d/m/Y'), 'a', $dFim->format('d/m/Y'), 'Valores em m3'], ';');
    foreach (CERTIFICACOES as $certID => $nome) {
        fputcsv($out, [], ';');
        $linha1 = [$nome];
        $linha2 = [''];
        foreach (PRODUTOS as $p) {
            foreach (ALEGACOES as $_ => $alegacao) {
                $linha1[] = $p;
                $linha2[] = $alegacao;
            }
        }
        fputcsv($out, $linha1, ';');
        fputcsv($out, $linha2, ';');
        foreach (LINHAS as $chave => $rotulo) {
            $linha = [$rotulo];
            foreach (campos() as $c) {
                $linha[] = $num($balancos[$certID][$chave][$c]);
            }
            fputcsv($out, $linha, ';');
        }
    }
    fclose($out);
    exit;
}

// ---------------------------------------------------------------------------
// Tabela de uma certificação (igual à da folha Balanço)
// ---------------------------------------------------------------------------
function renderTabela($nome, array $balanco) {
    ob_start();
    ?>
    <div class="table-container balanco-tabela">
        <table class="table">
            <thead>
                <tr>
                    <th rowspan="2" class="balanco-rotulo"><?= h($nome) ?></th>
                    <?php foreach (PRODUTOS as $p): ?>
                        <th colspan="2" class="text-center grupo-inicio"><?= h($p) ?></th>
                    <?php endforeach; ?>
                </tr>
                <tr>
                    <?php foreach (PRODUTOS as $p): ?>
                        <?php $primeiro = true; foreach (ALEGACOES as $alegacao): ?>
                            <th class="text-center <?= $primeiro ? 'grupo-inicio' : '' ?>"><?= h($alegacao) ?></th>
                        <?php $primeiro = false; endforeach; ?>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach (LINHAS as $chave => $rotulo): ?>
                <tr class="<?= $chave === 'existencias' ? 'balanco-total' : '' ?>">
                    <td class="balanco-rotulo"><?= h($rotulo) ?></td>
                    <?php foreach (PRODUTOS as $p): ?>
                        <?php $primeiro = true; foreach (ALEGACOES as $sufixo => $_): ?>
                            <?php
                                $v = $balanco[$chave][$p . $sufixo];
                                $classe = 'text-end';
                                if ($primeiro) $classe .= ' grupo-inicio';
                                if (abs($v) < 0.0005)  $classe .= ' valor-zero';
                                elseif ($v < 0)        $classe .= ' valor-negativo';
                            ?>
                            <td class="<?= $classe ?>"><?= formatarVolume($v) ?></td>
                        <?php $primeiro = false; endforeach; ?>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
    return ob_get_clean();
}

$paramsExport = http_build_query(['data_inicio' => $ini, 'data_fim' => $fim, 'export' => 'csv']);
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <title>Balanço de Certificação</title>
    <?php include 'header.php'; ?>
    <style>
        .filtros { background: var(--superficie); border-radius: 10px; box-shadow: var(--sombra); padding: 12px 16px; margin-bottom: 16px; }
        .filtros .form-label { font-size: 12px; margin-bottom: 2px; }
        .filtros .atalhos a { font-size: 12px; }
        .balanco-bloco { margin-bottom: 22px; }
        .balanco-bloco h3 { font-size: 1.1rem; font-weight: 600; margin: 0 0 8px; }
        .balanco-tabela .table th, .balanco-tabela .table td { white-space: nowrap; }
        .balanco-tabela .balanco-rotulo { text-align: left; font-weight: 600; min-width: 130px; }
        .balanco-tabela td.text-end { font-variant-numeric: tabular-nums; }
        .balanco-tabela .grupo-inicio { border-left: 2px solid var(--borda); }
        .balanco-tabela .balanco-total td { font-weight: 700; border-top: 2px solid var(--borda); background: var(--superficie-2); }
        .valor-zero { color: var(--texto-suave); }
        .valor-negativo { color: #dc3545; }
        details.como-calcula { font-size: 13px; color: var(--texto-suave); }
        details.como-calcula li { margin-bottom: 2px; }
        @media print {
            .no-print, .navbar { display: none !important; }
            .table-container { box-shadow: none; }
        }
    </style>
</head>
<body>
<?php include 'menu.php'; ?>

<div class="container-fluid">
    <h2>Balanço de Certificação</h2>

    <form method="get" class="filtros no-print">
        <div class="row g-2 align-items-end">
            <div class="col-auto">
                <label class="form-label" for="data_inicio">De</label>
                <input type="date" class="form-control form-control-sm" id="data_inicio" name="data_inicio" value="<?= h($ini) ?>" required>
            </div>
            <div class="col-auto">
                <label class="form-label" for="data_fim">a</label>
                <input type="date" class="form-control form-control-sm" id="data_fim" name="data_fim" value="<?= h($fim) ?>" required>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-calculator"></i> Calcular</button>
            </div>
            <div class="col-auto ms-auto d-flex gap-2">
                <a class="btn btn-outline-secondary btn-sm" href="?<?= h($paramsExport) ?>"><i class="bi bi-file-earmark-spreadsheet"></i> Exportar CSV</a>
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer"></i> Imprimir</button>
            </div>
        </div>
        <div class="atalhos mt-2">
            <?php foreach ($presets as $rotulo => [$a, $b]): ?>
                <a class="me-3" href="?<?= h(http_build_query(['data_inicio' => $a, 'data_fim' => $b])) ?>"><?= h($rotulo) ?></a>
            <?php endforeach; ?>
        </div>
    </form>

    <p class="mb-3">
        <strong>De <?= h($dIni->format('d/m/Y')) ?> a <?= h($dFim->format('d/m/Y')) ?></strong>
        <span class="text-muted">— todos os valores em m³</span>
    </p>

    <?php if ($trocadas): ?>
        <div class="alert alert-info py-2">A data inicial era posterior à final; as datas foram trocadas.</div>
    <?php endif; ?>
    <?php if ($fim > $hoje->format('Y-m-d')): ?>
        <div class="alert alert-info py-2">O intervalo termina no futuro: o balanço só inclui o que já está registado até hoje (não prevê vendas nem caducidades futuras).</div>
    <?php endif; ?>
    <?php if ($porProcessar > 0): ?>
        <div class="alert alert-info py-2">
            Há <?= $porProcessar ?> crédito(s) já fora de validade ainda por processar pelo <code>cron_caducidade</code>.
            Estão incluídos em Caducidade, na data de validade de cada um.
        </div>
    <?php endif; ?>
    <?php if (!empty($desconhecidos)): ?>
        <div class="alert alert-warning py-2">
            Existem movimentos de tipo desconhecido que não entram no balanço: <strong><?= h(implode(', ', $desconhecidos)) ?></strong>.
        </div>
    <?php endif; ?>

    <?php foreach (CERTIFICACOES as $certID => $nome): ?>
        <div class="balanco-bloco">
            <?= renderTabela($nome, $balancos[$certID]) ?>
        </div>
    <?php endforeach; ?>

    <?php if ($conferir): ?>
        <?php if (empty($diferencas)): ?>
            <div class="alert alert-success py-2 no-print"><i class="bi bi-check-circle"></i> Os saldos do razão batem certo com os créditos disponíveis hoje.</div>
        <?php else: ?>
            <div class="alert alert-warning no-print">
                <i class="bi bi-exclamation-triangle"></i>
                O saldo do razão de movimentos difere dos créditos disponíveis hoje (<code>tblcreditos</code>). Convém verificar (por exemplo com <code>fix_creditos_and_movements.php</code>).
                <div class="table-responsive mt-2">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Certificação</th><th>Campo</th><th class="text-end">Razão</th><th class="text-end">Créditos</th><th class="text-end">Diferença</th></tr></thead>
                        <tbody>
                        <?php foreach ($diferencas as $nome => $campos) foreach ($campos as $c => $d): ?>
                            <tr>
                                <td><?= h($nome) ?></td><td><?= h($c) ?></td>
                                <td class="text-end"><?= formatarVolume($d['razao']) ?></td>
                                <td class="text-end"><?= formatarVolume($d['creditos']) ?></td>
                                <td class="text-end"><?= ($d['dif'] > 0 ? '+' : '') . formatarVolume($d['dif']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <details class="como-calcula no-print">
        <summary>Como é calculado</summary>
        <ul class="mt-2">
            <li><strong>Transporte</strong>: existências no fim do dia anterior à data inicial.</li>
            <li><strong>Créditos</strong>: créditos com data de criação dentro do intervalo.</li>
            <li><strong>Vendas</strong>: saídas por venda com data de venda dentro do intervalo, já descontadas as devoluções.</li>
            <li><strong>Caducidade</strong>: o que sobrou de créditos cuja validade terminou dentro do intervalo.</li>
            <li><strong>Existências</strong>: Transporte + Créditos − Vendas − Caducidade, ou seja, o que existe na data final.</li>
        </ul>
    </details>
</div>
</body>
</html>
