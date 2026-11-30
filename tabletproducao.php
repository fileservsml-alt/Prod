<?php
require_once "config.php";
checkAuth();

// ---------------------------------------------------------------------------
// Cargas em produção (estado 2): progresso total e por medida.
// Mesmos critérios do plano em produção do PC (planoemprod.php):
//   necessário = Qty das medidas da nota de produção; feito = malotes da carga (não cancelados).
// A página atualiza-se sozinha (pede só os cartões a ?fragmento=1).
// ---------------------------------------------------------------------------

function fetchCargasEmProducao($link) {
    $sql = "SELECT c.CargasID, c.Carga, c.Nprod, c.Ordem,
                   cl.Abreviado, cl.Nome AS ClienteNome,
                   l.linha AS LinhaNome, n.DataEntrega
            FROM tblcargas c
            JOIN tblnprod n ON c.Nprod = n.NprodID
            LEFT JOIN tblclientes cl ON cl.ClienteID = c.Cliente
            LEFT JOIN tbllinha l ON l.linhaID = n.Linha
            WHERE c.Estado = 2 AND n.Estado = 2
            ORDER BY c.Ordem ASC, c.Carga ASC";
    $res = $link->query($sql);
    return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

// Medidas de cada carga: [CargasID => [ ['medida'=>, 'qtd'=>, 'total'=>, 'segunda'=>], ... ]]
function fetchMedidasPorCarga($link, array $cargaIds) {
    if (empty($cargaIds)) return [];
    $marcas = implode(',', array_fill(0, count($cargaIds), '?'));
    $sql = "SELECT c.CargasID, np.medida_part AS medida,
                   SUM(np.Qty) AS total,
                   MAX(np.segunda) AS segunda,
                   (SELECT COUNT(*) FROM tblmalotes m
                     WHERE m.Carga = c.CargasID AND m.medida_part = np.medida_part AND m.Estado != 0) AS qtd
            FROM tblcargas c
            JOIN tblmalotesnprod np ON np.Nprod = c.Nprod AND np.Estado != 0
            WHERE c.CargasID IN ($marcas)
            GROUP BY c.CargasID, np.medida_part
            ORDER BY c.CargasID, np.medida_part";
    $stmt = $link->prepare($sql);
    $stmt->bind_param(str_repeat('i', count($cargaIds)), ...$cargaIds);
    $stmt->execute();
    $res = $stmt->get_result();
    $out = [];
    while ($r = $res->fetch_assoc()) {
        $out[$r['CargasID']][] = $r;
    }
    $stmt->close();
    return $out;
}

// Hora do último malote de cada carga: [CargasID => 'Y-m-d H:i:s']
function fetchUltimoMalote($link, array $cargaIds) {
    if (empty($cargaIds)) return [];
    $marcas = implode(',', array_fill(0, count($cargaIds), '?'));
    $stmt = $link->prepare("SELECT Carga, MAX(created_at) AS ultimo FROM tblmalotes
                            WHERE Carga IN ($marcas) AND Estado != 0 GROUP BY Carga");
    $stmt->bind_param(str_repeat('i', count($cargaIds)), ...$cargaIds);
    $stmt->execute();
    $res = $stmt->get_result();
    $out = [];
    while ($r = $res->fetch_assoc()) {
        $out[$r['Carga']] = $r['ultimo'];
    }
    $stmt->close();
    return $out;
}

function h($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

function percentagem($feito, $total) {
    return $total > 0 ? (int) min(100, round($feito * 100 / $total)) : 0;
}

// "14:32" se for hoje, senão "21/10 14:32"
function formatarHora($datahora) {
    $t = strtotime($datahora);
    if (!$t) return '';
    return date('Y-m-d', $t) === date('Y-m-d') ? date('H:i', $t) : date('d/m H:i', $t);
}

function renderizarCargas($link) {
    $cargas = fetchCargasEmProducao($link);
    $ids = array_map('intval', array_column($cargas, 'CargasID'));
    $medidas = fetchMedidasPorCarga($link, $ids);
    $ultimos = fetchUltimoMalote($link, $ids);

    ob_start();
    if (empty($cargas)) {
        ?>
        <div class="alert alert-info prod-vazio" role="alert">
            <i class="bi bi-info-circle"></i> Não há cargas em produção neste momento.
        </div>
        <?php
        return ob_get_clean();
    }

    foreach ($cargas as $c) {
        $cid = (int) $c['CargasID'];
        $lista = $medidas[$cid] ?? [];
        $feitoTotal = 0;
        $necessarioTotal = 0;
        foreach ($lista as $m) {
            $feitoTotal += (int) $m['qtd'];
            $necessarioTotal += (int) $m['total'];
        }
        $pct = percentagem($feitoTotal, $necessarioTotal);
        $completa = $necessarioTotal > 0 && $feitoTotal >= $necessarioTotal;
        $cliente = !empty($c['Abreviado']) ? $c['Abreviado'] : ucfirst($c['ClienteNome'] ?? 'Cliente desconhecido');
        $classe = $completa ? 'completa' : ($feitoTotal === 0 ? 'parada' : '');
        ?>
        <article class="prod-card <?= $classe ?>">
            <div class="prod-topo">
                <span class="prod-carga"><?= h($c['Carga']) ?></span>
                <span class="prod-cliente"><?= h($cliente) ?></span>
            </div>
            <div class="prod-meta">
                <?php if (!empty($c['LinhaNome'])): ?>
                    <span class="prod-chip"><i class="bi bi-diagram-3"></i> <?= h($c['LinhaNome']) ?></span>
                <?php endif; ?>
                <?php if (!empty($c['DataEntrega']) && strtotime($c['DataEntrega'])): ?>
                    <span class="prod-chip"><i class="bi bi-calendar-event"></i> Entrega <?= h(date('d/m', strtotime($c['DataEntrega']))) ?></span>
                <?php endif; ?>
                <?php if (!empty($ultimos[$cid])): ?>
                    <span class="prod-chip"><i class="bi bi-clock-history"></i> Último malote <?= h(formatarHora($ultimos[$cid])) ?></span>
                <?php else: ?>
                    <span class="prod-chip"><i class="bi bi-hourglass"></i> Ainda sem malotes</span>
                <?php endif; ?>
            </div>

            <div class="prod-total">
                <div class="prod-total-num">
                    <span><strong><?= $feitoTotal ?></strong> / <?= $necessarioTotal ?> malotes</span>
                    <span><?= $completa ? 'Completa' : 'Faltam ' . max(0, $necessarioTotal - $feitoTotal) ?></span>
                </div>
                <div class="progress" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100">
                    <div class="progress-bar <?= $completa ? 'bg-success' : '' ?>" style="width: <?= $pct ?>%"><?= $pct ?>%</div>
                </div>
            </div>

            <?php if (!empty($lista)): ?>
            <ul class="prod-medidas">
                <?php foreach ($lista as $m):
                    $qtd = (int) $m['qtd'];
                    $tot = (int) $m['total'];
                    $mp = percentagem($qtd, $tot);
                    $mcompleta = $tot > 0 && $qtd >= $tot;
                    $mclasse = $mcompleta ? 'completa' : ($qtd === 0 ? 'espera' : '');
                ?>
                <li class="prod-medida <?= $mclasse ?>">
                    <span class="prod-medida-nome">
                        <?php if ($mcompleta): ?><i class="bi bi-check-circle-fill"></i><?php endif; ?>
                        <?= h($m['medida']) ?>
                        <small><?= ((int) $m['segunda'] === 1) ? '1ª/2ª' : '1ª' ?></small>
                    </span>
                    <span class="prod-medida-qtd"><?= $qtd ?>/<?= $tot ?></span>
                    <div class="progress" role="progressbar" aria-valuenow="<?= $mp ?>" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar <?= $mcompleta ? 'bg-success' : 'bg-info' ?>" style="width: <?= $mp ?>%"><?= $mp ?>%</div>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </article>
        <?php
    }
    return ob_get_clean();
}

// Pedido de atualização automática: devolve só os cartões
if (isset($_GET['fragmento'])) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Fragmento: 1');   // permite ao JS distinguir de um redirecionamento para o login
    echo renderizarCargas($link);
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <?php include 'tabletheader.php'; ?>
    <title>Cargas em produção</title>
</head>
<body>
    <?php include 'tabletmenu.php'; ?>

    <h1 class="titulo-pagina">Cargas em produção</h1>

    <div class="prod-barra">
        <span id="estadoAtualizacao"><i class="bi bi-arrow-repeat"></i> Atualiza sozinho a cada 30 segundos</span>
        <button type="button" class="btn btn-outline-primary" id="btnAtualizar">
            <i class="bi bi-arrow-clockwise"></i> Atualizar agora
        </button>
    </div>

    <div class="prod-lista" id="listaProducao">
        <?= renderizarCargas($link) ?>
    </div>

    <script>
    (function () {
        var lista = document.getElementById('listaProducao');
        var estado = document.getElementById('estadoAtualizacao');
        var botao = document.getElementById('btnAtualizar');
        var aAtualizar = false;

        function hora() {
            var d = new Date();
            return d.toLocaleTimeString('pt-PT', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        }

        function atualizar() {
            if (aAtualizar) return;
            aAtualizar = true;
            botao.disabled = true;
            fetch('tabletproducao.php?fragmento=1', { cache: 'no-store', credentials: 'same-origin' })
                .then(function (r) {
                    if (!r.ok || !r.headers.get('X-Fragmento')) { window.location.reload(); return null; } // sessão expirada
                    return r.text();
                })
                .then(function (html) {
                    if (html === null) return;
                    lista.innerHTML = html;
                    estado.innerHTML = '<i class="bi bi-check-circle text-success"></i> Atualizado às ' + hora();
                })
                .catch(function () {
                    estado.innerHTML = '<i class="bi bi-wifi-off text-danger"></i> Sem ligação — a tentar de novo';
                })
                .finally(function () { aAtualizar = false; botao.disabled = false; });
        }

        botao.addEventListener('click', atualizar);
        setInterval(function () { if (!document.hidden) atualizar(); }, 30000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) atualizar(); });
    })();
    </script>
</body>
</html>
