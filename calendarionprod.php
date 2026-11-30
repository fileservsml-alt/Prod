<?php
require_once "config.php";
require_once "functions.php";
checkAuth();

// Paleta de cores base, atribuída ciclicamente a cada linha existente em tbllinha
$paleta = ['#f5e800', '#87dbfa', '#8f6901', '#76b7b2', '#59a14f', '#edc948', '#b07aa1', '#ff9da7', '#9c755f', '#bab0ac'];
$corDefeito = '#9c9c9c';
$corCargaPronta = '#28a745'; // verde - carga no estado 7 ("pronta a carregar")

// Busca as linhas de produção (tbllinha: LinhaID = índice, Linha = nome)
$linhas = [];      // LinhaID => Nome
$corLinha = [];    // LinhaID => cor hex
$sql = "SELECT LinhaID, Linha FROM tbllinha WHERE Agenda = 1 ORDER BY LinhaID";
$result = mysqli_query($link, $sql);
if (!$result) {
    die("Erro ao procurar linhas de produção: " . mysqli_error($link));
}
$i = 0;
while ($row = mysqli_fetch_assoc($result)) {
    $linhas[$row['LinhaID']] = $row['Linha'];
    $corLinha[$row['LinhaID']] = $paleta[$i % count($paleta)];
    $i++;
}

// Mês selecionado: define o mês do calendário da esquerda (a lista também filtra por este mês).
// O calendário da direita mostra sempre o mês seguinte a este.
$mesSelecionado = $_GET['mes'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $mesSelecionado)) {
    $mesSelecionado = date('Y-m');
}
list($anoSel, $mesSel) = explode('-', $mesSelecionado);
$anoSel = (int) $anoSel;
$mesSel = (int) $mesSel;

$mesEsquerdaISO  = date('Y-m-d', strtotime($mesSelecionado . '-01'));
$mesDireitaISO   = date('Y-m-d', strtotime($mesSelecionado . '-01 +1 month'));

// Procura as medidas dos malotes associados a uma nota (mesma lógica do planodenprod.php)
function buscarMedidasNprod($link, $nprodid) {
    $medidas = [];
    $sqlMal = "SELECT medida_part, segunda, COUNT(*) as total
               FROM tblmalotesnprod
               WHERE Nprod = ? AND Estado = 1
               GROUP BY medida_part, segunda
               ORDER BY Part_length, Part_width, Part_thick ASC";
    if ($stmtMal = mysqli_prepare($link, $sqlMal)) {
        mysqli_stmt_bind_param($stmtMal, "i", $nprodid);
        mysqli_stmt_execute($stmtMal);
        $resMal = mysqli_stmt_get_result($stmtMal);
        while ($mal = mysqli_fetch_assoc($resMal)) {
            $medidas[] = $mal['medida_part'] . ($mal['segunda'] == 1 ? ' 1ª/2ª' : ' 1ª');
        }
        mysqli_stmt_close($stmtMal);
    }
    return implode(' - ', $medidas);
}

// Busca as notas de produção por planear (Estado = 1, planeada = 0), com dados do cliente e da linha.
// Mostra sempre as não agendadas (sem DataEntrega); as agendadas só aparecem se caírem no mês
// selecionado E não forem uma data já passada. Estas são as que aparecem na lista lateral E no calendário.
$sql = "SELECT n.NprodID, n.Nprod, n.DataEntrega, n.Linha, n.Certificado, n.Pedido,
               c.Nome AS ClienteNome, c.Abreviado AS ClienteAbreviado,
               l.Linha AS LinhaNome
        FROM tblnprod n
        JOIN tblclientes c ON n.Cliente = c.ClienteID
        LEFT JOIN tbllinha l ON n.Linha = l.LinhaID
        WHERE n.Estado = 1 AND n.planeada = 0
          AND (
                n.DataEntrega IS NULL
                OR (YEAR(n.DataEntrega) = ? AND MONTH(n.DataEntrega) = ? AND n.DataEntrega >= CURDATE())
              )
        ORDER BY (n.DataEntrega IS NULL) DESC, n.DataEntrega ASC, n.NprodID DESC";
$notas = [];
if ($stmt = mysqli_prepare($link, $sql)) {
    mysqli_stmt_bind_param($stmt, "ii", $anoSel, $mesSel);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $notas[] = $row;
    }
    mysqli_stmt_close($stmt);
} else {
    die("Erro ao procurar notas de produção: " . mysqli_error($link));
}
foreach ($notas as &$n) {
    $n['Medidas'] = buscarMedidasNprod($link, $n['NprodID']);
}
unset($n);

// Notas já planeadas (planeada = 1), cuja carga associada ainda não ultrapassou o estado 7.
// Aparecem SÓ no calendário (não na lista lateral), a verde quando a carga está no estado 7.
$sqlExtra = "SELECT n.NprodID, n.Nprod, n.DataEntrega, n.Linha, n.Certificado, n.Pedido,
                    c.Nome AS ClienteNome, c.Abreviado AS ClienteAbreviado,
                    l.Linha AS LinhaNome,
                    crg.Estado AS EstadoCarga
             FROM tblnprod n
             JOIN tblclientes c ON n.Cliente = c.ClienteID
             LEFT JOIN tbllinha l ON n.Linha = l.LinhaID
             JOIN tblcargas crg ON crg.Nprod = n.NprodID
             WHERE n.Estado = 1 AND n.planeada = 1
               AND n.DataEntrega IS NOT NULL
               AND crg.Estado > 0 AND crg.Estado <= 7";
$notasExtra = [];
$resultExtra = mysqli_query($link, $sqlExtra);
if ($resultExtra) {
    while ($row = mysqli_fetch_assoc($resultExtra)) {
        $notasExtra[] = $row;
    }
} else {
    die("Erro ao procurar notas planeadas para o calendário: " . mysqli_error($link));
}
foreach ($notasExtra as &$n) {
    $n['Medidas'] = buscarMedidasNprod($link, $n['NprodID']);
}
unset($n);

// Junta as duas listas apenas para gerar os eventos do calendário (a lista lateral usa só $notas)
$notasCalendario = array_merge($notas, $notasExtra);
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/locales/pt.global.min.js"></script>
    <style>
        .calendar-box {
            background: var(--superficie);
            border: 1px solid var(--borda);
            border-radius: 6px;
            padding: 15px;
            margin-bottom: 20px;
        }

        /* Fins de semana com fundo diferente (classes atribuídas automaticamente pelo FullCalendar) */
        .fc-day-sat, .fc-day-sun {
            background-color: #f2f4f7;
        }

        .fc-event.fc-event-linha {
            cursor: pointer;
            border-width: 0;
        }

        #nprod-list-panel {
            max-height: 80vh;
            overflow-y: auto;
            padding-right: 4px;
        }

        #nprod-draggable-list {
            margin: 0;
            padding: 0;
        }

        .nprod-item {
            background: var(--superficie);
            border: 1px solid var(--borda);
            border-left-width: 6px;
            border-radius: 4px;
            padding: 8px 10px;
            margin-bottom: 8px;
            cursor: grab;
            transition: box-shadow 0.15s ease, background-color 0.15s ease;
        }

        .nprod-item:hover {
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.12);
        }

        .nprod-item:active {
            cursor: grabbing;
        }

        .nprod-item.drop-hover {
            background-color: #eef6ff;
            border-color: #90c2ff;
        }

        .nprod-item .entrega-badge {
            white-space: nowrap;
        }

        .nprod-item .nota-linha {
            font-size: 0.8rem;
            color: var(--texto-suave);
            margin-top: 4px;
        }

        .nprod-item .nota-medidas {
            font-size: 0.8rem;
            color: var(--texto-suave);
        }

        .linha-badge {
            color: #fff;
            font-size: 0.75rem;
        }

        .nprod-item .acoes-nota {
            white-space: nowrap;
        }

        /* Chips de linhas, arrastáveis para cima de uma nota */
        #linhas-panel {
            margin-bottom: 1rem;
        }

        .linha-chip {
            display: inline-block;
            color: #fff;
            padding: 5px 12px;
            border-radius: 999px;
            font-size: 0.85rem;
            margin: 0 8px 8px 0;
            cursor: grab;
            user-select: none;
        }

        .linha-chip:active {
            cursor: grabbing;
        }

        .ui-draggable-dragging {
            z-index: 2000;
            opacity: 0.9;
        }

        /* Conteúdo do tooltip do calendário */
        .nprod-tooltip-content {
            text-align: left;
            font-size: 0.8rem;
        }

        .nprod-tooltip-content strong {
            display: block;
            margin-bottom: 2px;
        }

        .tooltip-inner {
            max-width: 260px;
            text-align: left;
        }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>

    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="mb-0">Agenda</h2>

            <div class="d-flex align-items-center">
                <div id="linhas-panel" class="me-3">
                    <?php foreach ($linhas as $linhaId => $linhaNome): ?>
                        <span class="linha-chip" data-linhaid="<?php echo $linhaId; ?>" style="background-color: <?php echo $corLinha[$linhaId]; ?>;">
                            <?php echo htmlspecialchars($linhaNome, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    <?php endforeach; ?>
                    <?php if (empty($linhas)): ?>
                        <span class="text-muted">Não existem linhas para a agenda.</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-8 col-md-7">
                <div class="row">
                    <div class="col-md-6">
                        <div class="calendar-box">
                            <div id="calendar-mes-esquerda"></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="calendar-box">
                            <div id="calendar-mes-direita"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4 col-md-5">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <a href="criarnprod.php" class="btn btn-primary">
                        <i class="bi bi-plus-lg"></i> Nova Nota de Produção
                    </a>
                    <form method="get" class="d-flex align-items-center gap-2">
                        <label for="mes-filtro" class="mb-0 small text-muted">Mês:</label>
                        <input type="month" id="mes-filtro" name="mes" value="<?php echo htmlspecialchars($mesSelecionado); ?>"
                               class="form-control form-control-sm" style="width: auto;"
                               onchange="this.form.submit()">
                    </form>
                </div>
                <div id="nprod-list-panel">
                    <ul id="nprod-draggable-list" class="list-unstyled">
                        <?php foreach ($notas as $n):
                            $linhaId = (int)$n['Linha'];
                            $temLinha = $linhaId > 0 && isset($corLinha[$linhaId]);
                            $corAtual = $temLinha ? $corLinha[$linhaId] : $corDefeito;
                            $nomeLinhaAtual = $temLinha ? $n['LinhaNome'] : 'Sem linha';
                            $clienteDisplay = !empty($n['ClienteAbreviado']) ? $n['ClienteAbreviado'] : ucfirst($n['ClienteNome']);
                            $temEntrega = !empty($n['DataEntrega']) && $n['DataEntrega'] !== '0000-00-00';
                            $tituloEvento = $n['Nprod'] . ' - ' . $clienteDisplay;
                        ?>
                        <li class="nprod-item"
                            style="border-left-color: <?php echo $corAtual; ?>;"
                            data-nprodid="<?php echo (int)$n['NprodID']; ?>"
                            data-linhaid="<?php echo $linhaId; ?>"
                            data-title="<?php echo htmlspecialchars($tituloEvento, ENT_QUOTES, 'UTF-8'); ?>"
                            data-cliente="<?php echo htmlspecialchars($clienteDisplay, ENT_QUOTES, 'UTF-8'); ?>"
                            data-pedido="<?php echo htmlspecialchars($n['Pedido'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                            data-medidas="<?php echo htmlspecialchars($n['Medidas'], ENT_QUOTES, 'UTF-8'); ?>"
                            data-dataentrega="<?php echo $temEntrega ? $n['DataEntrega'] : ''; ?>">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <strong>Cliente:</strong> <?php echo htmlspecialchars($clienteDisplay, ENT_QUOTES, 'UTF-8'); ?>
                                    <?php echo getCertificacaoHtml($n['Certificado'], 'badge'); ?>
                                        <span class="badge linha-badge" style="background-color: <?php echo $corAtual; ?>;">
                                            <?php echo htmlspecialchars($nomeLinhaAtual, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                        <?php if ($temEntrega): ?>
                                            <span class="badge bg-secondary entrega-badge">
                                                <?php echo date('d/m/Y', strtotime($n['DataEntrega'])); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border entrega-badge">Por agendar</span>
                                        <?php endif; ?>
                                    <div class="nota-medidas">
                                        <?php echo $n['Medidas'] !== '' ? htmlspecialchars($n['Medidas'], ENT_QUOTES, 'UTF-8') : '—'; ?>
                                    </div>
                                </div>

                                <div class="text-end acoes-nota d-flex gap-1">
                                    <a href="editarnprod.php?nprod=<?php echo (int)$n['NprodID']; ?>"
                                       class="btn btn-outline-primary btn-sm" title="Editar Nota">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <button type="button" class="btn btn-outline-success btn-sm btn-planear"
                                            data-nprodid="<?php echo (int)$n['NprodID']; ?>"
                                            title="Marcar como planeada">
                                        <i class="bi bi-check2-square"></i>
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm btn-cancelar"
                                            data-nprodid="<?php echo (int)$n['NprodID']; ?>"
                                            title="Cancelar Nota">
                                        <i class="bi bi-x-octagon"></i>
                                    </button>
                                </div>
                            </div>
                        </li>
                        <?php endforeach; ?>

                        <?php if (empty($notas)): ?>
                        <li class="text-muted">Não existem notas de produção para mostrar.</li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <script>
    // Informação das linhas (nome + cor) para atualizar a interface sem recarregar a página
    var linhasInfo = {
        <?php foreach ($linhas as $linhaId => $linhaNome): ?>
        "<?php echo $linhaId; ?>": { nome: "<?php echo addslashes($linhaNome); ?>", cor: "<?php echo $corLinha[$linhaId]; ?>" },
        <?php endforeach; ?>
    };

    // Eventos iniciais dos calendários: notas por planear com DataEntrega definida + notas já
    // planeadas cuja carga ainda não ultrapassou o estado 7 (estas últimas só aparecem aqui,
    // nunca na lista lateral). extendedProps guarda a info usada no tooltip ao passar o rato.
    var initialEvents = [
        <?php foreach ($notasCalendario as $n):
            if (empty($n['DataEntrega']) || $n['DataEntrega'] === '0000-00-00') continue;
            $linhaId = (int)$n['Linha'];
            $temLinha = $linhaId > 0 && isset($corLinha[$linhaId]);
            $estadoCarga = $n['EstadoCarga'] ?? null;
            $corAtual = ($estadoCarga !== null && (int)$estadoCarga === 7)
                ? $corCargaPronta
                : ($temLinha ? $corLinha[$linhaId] : $corDefeito);
            $nomeLinhaAtual = $temLinha ? $n['LinhaNome'] : 'Sem linha';
            $clienteDisplay = !empty($n['ClienteAbreviado']) ? $n['ClienteAbreviado'] : ucfirst($n['ClienteNome']);
            $tituloEvento = !empty($n['Nprod']) ? ($n['Nprod'] . ' - ' . $clienteDisplay) : $clienteDisplay;
        ?>
        {
            id: '<?php echo (int)$n['NprodID']; ?>',
            title: '<?php echo addslashes($tituloEvento); ?>',
            start: '<?php echo $n['DataEntrega']; ?>',
            allDay: true,
            classNames: ['fc-event-linha'],
            backgroundColor: '<?php echo $corAtual; ?>',
            borderColor: '<?php echo $corAtual; ?>',
            extendedProps: {
                cliente: '<?php echo addslashes($clienteDisplay); ?>',
                pedido: '<?php echo addslashes($n['Pedido'] ?? ''); ?>',
                linha: '<?php echo addslashes($nomeLinhaAtual); ?>',
                medidas: '<?php echo addslashes($n['Medidas']); ?>',
                dataentrega: '<?php echo $n['DataEntrega']; ?>',
                estadoCarga: <?php echo $estadoCarga !== null ? (int)$estadoCarga : 'null'; ?>
            }
        },
        <?php endforeach; ?>
    ];

    document.addEventListener('DOMContentLoaded', function () {
        var listEl = document.getElementById('nprod-draggable-list');

        // --- Arrastar notas para o calendário (define DataEntrega) ---
        new FullCalendar.Draggable(listEl, {
            itemSelector: '.nprod-item',
            eventData: function (el) {
                var linhaId = el.getAttribute('data-linhaid');
                var info = linhasInfo[linhaId];
                var cor = info ? info.cor : '<?php echo $corDefeito; ?>';
                return {
                    id: el.getAttribute('data-nprodid'),
                    title: el.getAttribute('data-title'),
                    classNames: ['fc-event-linha'],
                    backgroundColor: cor,
                    borderColor: cor,
                    extendedProps: {
                        cliente: el.getAttribute('data-cliente'),
                        pedido: el.getAttribute('data-pedido'),
                        linha: info ? info.nome : 'Sem linha',
                        medidas: el.getAttribute('data-medidas'),
                        dataentrega: '',
                        estadoCarga: null
                    }
                };
            }
        });

        function salvarDataEntrega(nprodid, dataStr, callback) {
            $.post('update_nprod_entrega.php', { action: 'set', nprodid: nprodid, dataentrega: dataStr }, function (resp) {
                callback(!!(resp && resp.success));
            }, 'json').fail(function () { callback(false); });
        }

        function limparDataEntrega(nprodid, callback) {
            $.post('update_nprod_entrega.php', { action: 'clear', nprodid: nprodid }, function (resp) {
                callback(!!(resp && resp.success));
            }, 'json').fail(function () { callback(false); });
        }

        function atualizarBadgeEntrega(nprodid, dataStr) {
            var li = listEl.querySelector('.nprod-item[data-nprodid="' + nprodid + '"]');
            if (!li) return;
            var entregaBadge = li.querySelector('.entrega-badge');
            if (!entregaBadge) return;

            if (dataStr) {
                var partes = dataStr.split('-'); // YYYY-MM-DD
                var formatado = partes[2] + '/' + partes[1] + '/' + partes[0];
                entregaBadge.className = 'badge bg-secondary entrega-badge';
                entregaBadge.textContent = formatado;
                li.setAttribute('data-dataentrega', dataStr);
            } else {
                entregaBadge.className = 'badge bg-light text-muted border entrega-badge';
                entregaBadge.textContent = 'Por agendar';
                li.setAttribute('data-dataentrega', '');
            }
        }

        function montarTooltipHtml(props) {
            var dataTxt = props.dataentrega
                ? props.dataentrega.split('-').reverse().join('/')
                : 'Por agendar';
            var html = '<div class="nprod-tooltip-content">' +
                   '<strong>Cliente:</strong> ' + (props.cliente || '') + '<br>' +
                   '<strong>Pedido:</strong> ' + (props.pedido || '—') + '<br>' +
                   '<strong>Linha:</strong> ' + (props.linha || 'Sem linha') + '<br>' +
                   '<strong>Entrega:</strong> ' + dataTxt + '<br>' +
                   '<strong>Medidas:</strong> ' + (props.medidas || '—');
            if (props.estadoCarga !== null && props.estadoCarga !== undefined) {
                html += '<br><strong>Estado Carga:</strong> ' +
                        (props.estadoCarga == 7 ? 'Pronta a carregar' : props.estadoCarga);
            }
            html += '</div>';
            return html;
        }

        // Cria um calendário e liga os eventos de arrastar/largar + tooltip
        function criarCalendario(elId, dataInicial) {
            var el = document.getElementById(elId);
            var calendar = new FullCalendar.Calendar(el, {
                initialView: 'dayGridMonth',
                initialDate: dataInicial,
                locale: 'pt',
                firstDay: 1, // semana começa à segunda-feira
                height: 'auto',
                editable: true,
                droppable: true,
                headerToolbar: { left: '', center: 'title', right: '' },
                events: initialEvents,

                eventDidMount: function (info) {
                    var tooltip = new bootstrap.Tooltip(info.el, {
                        title: montarTooltipHtml(info.event.extendedProps),
                        html: true,
                        placement: 'top',
                        trigger: 'hover',
                        container: 'body'
                    });
                    info.el._nprodTooltip = tooltip;
                },

                eventWillUnmount: function (info) {
                    if (info.el._nprodTooltip) {
                        info.el._nprodTooltip.dispose();
                    }
                },

                eventReceive: function (info) {
                    var nprodid = info.event.id;
                    var dataStr = info.event.startStr;
                    salvarDataEntrega(nprodid, dataStr, function (ok) {
                        if (!ok) {
                            alert('Não foi possível guardar a data de entrega.');
                            info.event.remove();
                            return;
                        }
                        info.event.setExtendedProp('dataentrega', dataStr);
                        atualizarBadgeEntrega(nprodid, dataStr);
                        // Reflete o evento também no outro calendário
                        outrosCalendarios.forEach(function (outro) {
                            if (outro !== calendar) {
                                var existente = outro.getEventById(nprodid);
                                if (existente) existente.remove();
                                var plain = info.event.toPlainObject({ collapseExtendedProps: false });
                                plain.start = dataStr;
                                outro.addEvent(plain);
                            }
                        });
                    });
                },

                eventDrop: function (info) {
                    var nprodid = info.event.id;
                    var dataStr = info.event.startStr;
                    salvarDataEntrega(nprodid, dataStr, function (ok) {
                        if (!ok) {
                            info.revert();
                            return;
                        }
                        info.event.setExtendedProp('dataentrega', dataStr);
                        atualizarBadgeEntrega(nprodid, dataStr);
                    });
                },

                eventClick: function (info) {
                    if (!confirm('Remover a data de entrega pretendida desta nota (' + info.event.title + ')?')) {
                        return;
                    }
                    var nprodid = info.event.id;
                    limparDataEntrega(nprodid, function (ok) {
                        if (ok) {
                            outrosCalendarios.forEach(function (cal) {
                                var ev = cal.getEventById(nprodid);
                                if (ev) ev.remove();
                            });
                            atualizarBadgeEntrega(nprodid, null);
                        } else {
                            alert('Não foi possível remover a data de entrega.');
                        }
                    });
                }
            });
            calendar.render();
            return calendar;
        }

        var calendarioEsquerda = criarCalendario('calendar-mes-esquerda', '<?php echo $mesEsquerdaISO; ?>');
        var calendarioDireita  = criarCalendario('calendar-mes-direita', '<?php echo $mesDireitaISO; ?>');
        var outrosCalendarios = [calendarioEsquerda, calendarioDireita];

        // --- Arrastar linhas para cima de uma nota (atribui Linha) ---
        $('.linha-chip').draggable({
            helper: 'clone',
            revert: 'invalid',
            revertDuration: 150,
            zIndex: 2000
        });

        $('.nprod-item').droppable({
            accept: '.linha-chip',
            hoverClass: 'drop-hover',
            tolerance: 'pointer',
            drop: function (event, ui) {
                var linhaId = ui.draggable.data('linhaid');
                var $li = $(this);
                var nprodid = $li.data('nprodid');
                atribuirLinha(nprodid, linhaId, $li);
            }
        });

        function atribuirLinha(nprodid, linhaid, $li) {
            $.post('update_nprod_linha.php', { nprodid: nprodid, linhaid: linhaid }, function (resp) {
                if (resp && resp.success) {
                    var info = linhasInfo[linhaid];
                    if (!info) return;
                    $li.css('border-left-color', info.cor);
                    $li.attr('data-linhaid', linhaid);
                    $li.find('.linha-badge').text(info.nome).css('background-color', info.cor);

                    outrosCalendarios.forEach(function (cal) {
                        var ev = cal.getEventById(nprodid);
                        if (ev) {
                            ev.setProp('backgroundColor', info.cor);
                            ev.setProp('borderColor', info.cor);
                            ev.setExtendedProp('linha', info.nome);
                        }
                    });
                } else {
                    alert('Não foi possível atribuir a linha.');
                }
            }, 'json').fail(function () {
                alert('Erro de comunicação ao atribuir a linha.');
            });
        }

        // --- Botão "Planear": atribui número sequencial (NP/CRG ano/nº), marca planeada = 1 e remove o cartão ---
        $(document).on('click', '.btn-planear', function () {
            var $btn = $(this);
            var nprodid = $btn.data('nprodid');
            if (!confirm('Marcar esta nota de produção como planeada? Vai ser atribuído um número de nota/carga.')) {
                return;
            }
            $btn.prop('disabled', true);
            $.post('update_nprod_planeada.php', { nprodid: nprodid }, function (resp) {
                if (resp && resp.success) {
                    alert('Nota de produção planeada com o número ' + resp.nprod + ' (carga ' + resp.carga + ').');
                    $btn.closest('.nprod-item').fadeOut(200, function () {
                        $(this).remove();
                    });
                    // Nota: o evento no calendário mantém-se (agora passa a ser controlado
                    // pela query de notas planeadas / estado da carga), pelo que não é removido aqui.
                } else {
                    alert('Não foi possível marcar a nota como planeada.' + (resp && resp.error ? '\n' + resp.error : ''));
                    $btn.prop('disabled', false);
                }
            }, 'json').fail(function () {
                alert('Erro de comunicação.');
                $btn.prop('disabled', false);
            });
        });

        // --- Botão "Cancelar": anula a nota e a carga associada (Estado = 0 em ambas) ---
        $(document).on('click', '.btn-cancelar', function () {
            var $btn = $(this);
            var nprodid = $btn.data('nprodid');
            if (!confirm('Tem a certeza que deseja cancelar esta nota de produção e a carga associada?\nEsta ação é irreversível.')) {
                return;
            }
            $btn.prop('disabled', true);
            $.post('update_nprod_cancelar.php', { nprodid: nprodid }, function (resp) {
                if (resp && resp.success) {
                    outrosCalendarios.forEach(function (cal) {
                        var ev = cal.getEventById(nprodid);
                        if (ev) ev.remove();
                    });
                    $btn.closest('.nprod-item').fadeOut(200, function () {
                        $(this).remove();
                    });
                } else {
                    alert('Não foi possível cancelar a nota.' + (resp && resp.error ? '\n' + resp.error : ''));
                    $btn.prop('disabled', false);
                }
            }, 'json').fail(function () {
                alert('Erro de comunicação.');
                $btn.prop('disabled', false);
            });
        });
    });
    </script>
</body>
</html>