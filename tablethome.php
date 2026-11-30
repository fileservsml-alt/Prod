<?php
require_once "config.php";
checkAuth();

if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header("location: index.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Contagens para as etiquetas dos botões (nunca devem impedir o menu de abrir)
function contarRegistos($link, $sql) {
    try {
        $res = $link->query($sql);
        $row = $res ? $res->fetch_row() : null;
        return $row ? (int) $row[0] : 0;
    } catch (Throwable $e) {
        return 0;
    }
}

$nProntas  = contarRegistos($link, "SELECT COUNT(*) FROM tblcargas WHERE Estado = 7");
$nProducao = contarRegistos($link, "SELECT COUNT(*) FROM tblcargas c JOIN tblnprod n ON c.Nprod = n.NprodID WHERE c.Estado = 2 AND n.Estado = 2");
$nQuimico  = contarRegistos($link, "SELECT COUNT(*) FROM tblcargas WHERE Estado = 6");

// Último lote em aberto (tratamento HT já criado)
$loteAberto = null;
try {
    $res = $link->query("SELECT LoteID FROM tbllotes WHERE Estado = 1 ORDER BY LoteID DESC LIMIT 1");
    $row = $res ? $res->fetch_assoc() : null;
    $loteAberto = $row['LoteID'] ?? null;
} catch (Throwable $e) {
    $loteAberto = null;
}

// ---------------------------------------------------------------------------
// MENU EM ÁRVORE — é aqui que se acrescentam/alteram opções.
//   filhos => ramo (ao tocar, encolhe e mostra as opções seguintes)
//   url    => folha (ao tocar, abre a página)
//   badge  => número a mostrar no botão (só aparece se > 0)
// ---------------------------------------------------------------------------
$htFilhos = [
    ['id' => 'novo', 'titulo' => 'Criar novo tratamento', 'icone' => 'bi-plus-circle', 'url' => 'tabletcriarlote.php'],
];
if ($loteAberto) {
    $htFilhos[] = ['id' => 'aberto', 'titulo' => 'Tratamento já criado', 'icone' => 'bi-folder2-open',
                   'url' => 'tableteditarlote.php?loteid=' . (int) $loteAberto];
}

$arvore = [
    ['id' => 'cargas', 'titulo' => 'Cargas', 'icone' => 'bi-truck', 'cor' => '#0d6efd', 'filhos' => [
        ['id' => 'prontas',  'titulo' => 'Cargas prontas',      'icone' => 'bi-box-seam',   'url' => 'tabletlistacargas.php', 'badge' => $nProntas],
        ['id' => 'producao', 'titulo' => 'Cargas em produção',  'icone' => 'bi-gear-wide-connected', 'url' => 'tabletproducao.php', 'badge' => $nProducao],
    ]],
    ['id' => 'tratamentos', 'titulo' => 'Tratamentos', 'icone' => 'bi-thermometer-half', 'cor' => '#198754', 'filhos' => [
        ['id' => 'quimico', 'titulo' => 'Tratamento Químico', 'icone' => 'bi-droplet-half', 'url' => 'tablettratquim.php', 'badge' => $nQuimico],
        ['id' => 'ht', 'titulo' => 'Tratamento HT', 'icone' => 'bi-fire', 'filhos' => $htFilhos],
    ]],
];
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <?php include 'tabletheader.php'; ?>
    <title>Tablet</title>
</head>
<body>
    <nav class="navbar">
        <div class="user-info">
            <span class="btn nav-btn btn-light disabled"><i class="bi bi-person-circle"></i> <?php echo htmlspecialchars($_SESSION['nome']); ?></span>
        </div>
        <div class="user-info">
            <?php if (!eEmpilhador()): ?>
            <button type="button" class="btn nav-btn btn-outline-light" onclick="window.location.href='mainmenu.php';">
                <i class="bi bi-display"></i> Menu principal
            </button>
            <?php endif; ?>
            <button type="button" class="btn nav-btn btn-danger" onclick="location.href='logout.php'" aria-label="Sair">
                <i class="bi bi-power"></i> Sair
            </button>
        </div>
    </nav>

    <?php if (isset($_SESSION['mensagem'])): ?>
        <div class="alert alert-info"><?php echo htmlspecialchars($_SESSION['mensagem']); unset($_SESSION['mensagem']); ?></div>
    <?php endif; ?>

    <main class="home-arvore">
        <div id="arvore" class="arv-raiz" role="tree"></div>
        <noscript>
            <div class="container-tablet">
                <a class="btn btn-primary btn-touch" href="tabletlistacargas.php">Cargas prontas</a>
                <a class="btn btn-primary btn-touch" href="tabletproducao.php">Cargas em produção</a>
                <a class="btn btn-success btn-touch" href="tablettratquim.php">Tratamento Químico</a>
                <a class="btn btn-success btn-touch" href="tabletcriarlote.php">Tratamento HT</a>
            </div>
        </noscript>
    </main>

    <script>
    (function () {
        var ARVORE = <?= json_encode($arvore, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var LOTE_ABERTO = <?= $loteAberto ? 'true' : 'false' ?>;
        var raiz = document.getElementById('arvore');

        // ---- construção do DOM a partir da árvore -------------------------------
        function criarNivel(nos, profundidade, corPai) {
            var nivel = document.createElement('div');
            nivel.className = 'arv-nivel';
            nivel.setAttribute('role', 'group');

            nos.forEach(function (no) {
                var el = document.createElement('div');
                el.className = 'arv-no';
                el.dataset.id = no.id;
                el.setAttribute('role', 'treeitem');
                var cor = no.cor || corPai;
                if (no.cor) el.style.setProperty('--cor', no.cor);

                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'arv-btn n' + Math.min(profundidade, 2);

                if (no.icone) {
                    var ic = document.createElement('i');
                    ic.className = 'bi ' + no.icone + ' arv-icone';
                    btn.appendChild(ic);
                }
                var tx = document.createElement('span');
                tx.className = 'arv-texto';
                tx.textContent = no.titulo;
                btn.appendChild(tx);

                if (no.filhos) {
                    var seta = document.createElement('i');
                    seta.className = 'bi bi-chevron-up arv-seta';
                    btn.appendChild(seta);
                    btn.setAttribute('aria-expanded', 'false');
                }
                if (no.badge && no.badge > 0) {
                    var b = document.createElement('span');
                    b.className = 'arv-badge';
                    b.textContent = no.badge;
                    btn.appendChild(b);
                }
                el.appendChild(btn);

                if (no.filhos) {
                    var filhos = document.createElement('div');
                    filhos.className = 'arv-filhos';
                    var interior = document.createElement('div');
                    interior.className = 'interior';
                    interior.appendChild(criarNivel(no.filhos, profundidade + 1, cor));
                    filhos.appendChild(interior);
                    el.appendChild(filhos);
                }

                btn.addEventListener('click', function () { aoTocar(el, no); });
                nivel.appendChild(el);
            });
            return nivel;
        }

        // ---- abrir / fechar ramos -----------------------------------------------
        // Animação em duas fases (ver tablet.css): os irmãos desaparecem, depois o ramo
        // ocupa a linha e mostra as opções seguintes. Os toques durante a animação são ignorados.
        var ocupado = false;
        function irmaos(el) {
            return Array.prototype.filter.call(el.parentNode.children, function (x) { return x !== el; });
        }
        function depois(ms, fn) { ocupado = true; setTimeout(function () { fn(); ocupado = false; }, ms); }

        function abrir(el, semAnimacao) {
            var outros = irmaos(el);
            el.classList.add('sel');
            el.firstChild.setAttribute('aria-expanded', 'true');
            outros.forEach(function (s) { s.classList.add('oculto'); });
            function fase2() {
                outros.forEach(function (s) { s.classList.add('fora'); });
                el.classList.add('aberto');
            }
            if (semAnimacao) { fase2(); return; }
            depois(220, fase2);
        }
        function fecharSimples(el) {       // sem animação (ramos mais fundos, já escondidos)
            var outros = irmaos(el);
            el.classList.remove('sel', 'aberto');
            if (el.firstChild.hasAttribute('aria-expanded')) el.firstChild.setAttribute('aria-expanded', 'false');
            outros.forEach(function (s) { s.classList.remove('fora', 'oculto'); });
        }
        function fechar(el) {
            var outros = irmaos(el);
            Array.prototype.forEach.call(el.querySelectorAll('.arv-no.sel'), fecharSimples);
            el.classList.remove('aberto');                    // fase 1: as opções de baixo recolhem
            depois(320, function () {                         // fase 2: os irmãos regressam
                el.classList.remove('sel');
                el.firstChild.setAttribute('aria-expanded', 'false');
                outros.forEach(function (s) { s.classList.remove('fora'); });
                requestAnimationFrame(function () {
                    outros.forEach(function (s) { s.classList.remove('oculto'); });
                });
                guardarCaminho();                             // o endereço só muda quando o ramo fecha
            });
        }

        // caminho aberto (ex.: "tratamentos/ht"), guardado no endereço para o botão "Voltar" regressar ao mesmo ponto
        function caminhoAtual() {
            var ids = [], nivel = raiz.firstChild;
            while (nivel) {
                var sel = nivel.querySelector(':scope > .arv-no.sel');
                if (!sel) break;
                ids.push(sel.dataset.id);
                nivel = sel.querySelector(':scope > .arv-filhos > .interior > .arv-nivel');
            }
            return ids.join('/');
        }
        function guardarCaminho() {
            var c = caminhoAtual();
            try { history.replaceState(null, '', c ? '#' + c : location.pathname + location.search); } catch (e) {}
        }
        function restaurar(caminho) {
            var nivel = raiz.firstChild;
            caminho.split('/').filter(Boolean).forEach(function (id) {
                if (!nivel) return;
                var el = nivel.querySelector(':scope > .arv-no[data-id="' + id.replace(/[^\w-]/g, '') + '"]');
                if (!el || !el.querySelector(':scope > .arv-filhos')) { nivel = null; return; }
                abrir(el, true);
                nivel = el.querySelector(':scope > .arv-filhos > .interior > .arv-nivel');
            });
        }

        function aoTocar(el, no) {
            if (ocupado) return;

            if (no.url) {

                // Criar novo tratamento: verificar se já existe um lote aberto
                if (no.id === 'novo' && LOTE_ABERTO) {

                    var confirmar = confirm(
                        'ATENÇÃO!\n\n' +
                        'Já existe um lote de tratamento HT aberto.\n\n' +
                        'Pretende realmente criar um novo lote?'
                    );

                    if (!confirmar) {
                        return;
                    }
                }

                guardarCaminho();
                window.location.href = no.url;
                return;
            }

            if (el.classList.contains('sel')) {
                fechar(el);
            } else {
                abrir(el, false);
                guardarCaminho();

                setTimeout(function () {
                    try {
                        el.scrollIntoView({
                            behavior: 'smooth',
                            block: 'center'
                        });
                    } catch (e) {}
                }, 260);
            }
        }

        raiz.appendChild(criarNivel(ARVORE, 0, '#0d6efd'));
        raiz.firstChild.classList.add('arv-raiz-nivel');

        if (location.hash.length > 1) {
            raiz.classList.add('sem-anim');            // ao regressar, aparece já aberto, sem animação
            restaurar(location.hash.substring(1));
            requestAnimationFrame(function () { requestAnimationFrame(function () { raiz.classList.remove('sem-anim'); }); });
        }
    })();
    </script>
</body>
</html>
