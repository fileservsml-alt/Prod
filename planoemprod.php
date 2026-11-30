<?php
require_once "config.php";
require_once "functions.php";
checkAuth();

$username = $_SESSION['username'] ?? null;

function fetchEmProd($link) {
    $stmt = $link->prepare("
        SELECT c.* 
        FROM tblcargas c
        JOIN tblnprod n ON c.Nprod = n.NprodID
        WHERE c.Estado = 2 AND n.Estado = 2
        ORDER BY c.Ordem ASC, c.Carga ASC;
    ");
    $stmt->execute();
    return $stmt->get_result();
}

function fetchClient($link, $clientId) {
    $stmt = $link->prepare("SELECT * FROM tblclientes WHERE ClienteID = ?");
    $stmt->bind_param("i", $clientId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function fetchMalotes($link, $cargaid) {
    $stmt = $link->prepare("
        SELECT 
            np.Medida_Part,
            (SELECT COUNT(DISTINCT m.MaloteID) 
             FROM tblmalotes m 
             WHERE m.Carga = ? 
             AND m.Medida_Part = np.Medida_Part) AS qtd,
            (SELECT SUM(npc.Qty) 
             FROM tblmalotesnprod npc 
             WHERE npc.Nprod = (SELECT Nprod FROM tblcargas WHERE CargasID = ?)
             AND npc.Medida_Part = np.Medida_Part
             AND npc.Estado != 0) AS qtdtotal,
            MAX(np.segunda) AS segunda_flag
        FROM tblmalotesnprod np
        WHERE np.Nprod = (SELECT Nprod FROM tblcargas WHERE CargasID = ?)
        AND np.Estado != 0
        GROUP BY np.Medida_Part
        ORDER BY np.Medida_Part ASC
    ");
    $stmt->bind_param("iii", $cargaid, $cargaid, $cargaid);
    $stmt->execute();
    $result = $stmt->get_result();
    $formattedResults = [];
    
    while ($row = $result->fetch_assoc()) {
        $row['qualidades'] = ($row['segunda_flag'] == 1) ? '1ª/2ª' : '1ª';
        $formattedResults[] = $row;
    }
    
    return $formattedResults;
}

function fetchCarga($link, $cargaid) {
    $stmt = $link->prepare("SELECT * FROM tblcargas WHERE CargasID = ?");
    $stmt->bind_param("i", $cargaid);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function fetchNprod($link, $cargaid){
    $stmt = $link->prepare("SELECT Nprod FROM tblcargas WHERE CargasID = ?");
    $stmt->bind_param("i", $cargaid);
    $stmt->execute();
    $stmt->bind_result($nprodid);
    $stmt->fetch();
    $stmt->close();
    return $nprodid;
}

function removeMalotesFromCanceledCarga($link, $cargaid){
    $stmt = $link->prepare("UPDATE tblmalotes SET Carga = NULL WHERE Carga = ?");
    $stmt->bind_param("i", $cargaid);
    $stmt->execute();
    $stmt->close();
}

/* =========================================================================
   FUNÇÕES PARA CÁLCULO DE TEMPO DE PRODUÇÃO E PREVISÃO DE CONCLUSÃO
   ========================================================================= */

/**
 * Retorna os blocos de trabalho válidos para um determinado dia
 * Horários: 08:00-10:00, 10:20-12:00 e 13:00-17:00
 */
function getWorkingWindowsForDay($dateTimestamp) {
    // Fim de semana (6 = Sábado, 0 = Domingo) -> sem produção
    $w = (int)date('w', $dateTimestamp);
    if ($w === 0 || $w === 6) {
        return [];
    }

    $dayStr = date('Y-m-d', $dateTimestamp);
    return [
        ['start' => strtotime("$dayStr 08:00:00"), 'end' => strtotime("$dayStr 10:00:00")],
        ['start' => strtotime("$dayStr 10:20:00"), 'end' => strtotime("$dayStr 12:00:00")],
        ['start' => strtotime("$dayStr 13:00:00"), 'end' => strtotime("$dayStr 17:00:00")],
    ];
}

/**
 * Calcula os segundos úteis de trabalho decorridos entre duas datas
 */
function getWorkingSecondsBetween($tStart, $tEnd) {
    if ($tStart >= $tEnd) {
        return 0;
    }

    $workingSeconds = 0;
    $currentDay = strtotime(date('Y-m-d', $tStart));
    $endDay = strtotime(date('Y-m-d', $tEnd));

    while ($currentDay <= $endDay) {
        $windows = getWorkingWindowsForDay($currentDay);
        foreach ($windows as $win) {
            $overlapStart = max($tStart, $win['start']);
            $overlapEnd = min($tEnd, $win['end']);
            if ($overlapEnd > $overlapStart) {
                $workingSeconds += ($overlapEnd - $overlapStart);
            }
        }
        $currentDay = strtotime('+1 day', $currentDay);
    }

    return $workingSeconds;
}

/**
 * Adiciona segundos de trabalho à hora atual, respeitando os horários de expediente
 */
function addWorkingSeconds($fromTimestamp, $secondsToAdd) {
    $curr = $fromTimestamp;
    $remaining = (float)$secondsToAdd;

    if ($remaining <= 0) {
        return $curr;
    }

    $maxDays = 30; // Proteção contra loops
    $dayCount = 0;

    while ($remaining > 0 && $dayCount < $maxDays) {
        $windows = getWorkingWindowsForDay($curr);

        foreach ($windows as $win) {
            if ($curr < $win['start']) {
                $curr = $win['start'];
            }
            if ($curr >= $win['end']) {
                continue;
            }

            $availableInWin = $win['end'] - $curr;
            if ($remaining <= $availableInWin) {
                $curr += (int)round($remaining);
                $remaining = 0;
                break;
            } else {
                $remaining -= $availableInWin;
                $curr = $win['end'];
            }
        }

        if ($remaining > 0) {
            // Salta para as 08:00 do dia seguinte
            $curr = strtotime('+1 day 08:00:00', strtotime(date('Y-m-d', $curr)));
            $dayCount++;
        }
    }

    return $curr;
}

/**
 * Subtrai segundos úteis de trabalho a um determinado timestamp
 */
function subWorkingSeconds($fromTimestamp, $secondsToSub) {
    $curr = $fromTimestamp;
    $remaining = (float)$secondsToSub;

    if ($remaining <= 0) {
        return $curr;
    }

    $maxDays = 30;
    $dayCount = 0;

    while ($remaining > 0 && $dayCount < $maxDays) {
        $windows = getWorkingWindowsForDay($curr);
        $windows = array_reverse($windows);

        foreach ($windows as $win) {
            if ($curr > $win['end']) {
                $curr = $win['end'];
            }
            if ($curr <= $win['start']) {
                continue;
            }

            $availableInWin = $curr - $win['start'];
            if ($remaining <= $availableInWin) {
                $curr -= (int)round($remaining);
                $remaining = 0;
                break;
            } else {
                $remaining -= $availableInWin;
                $curr = $win['start'];
            }
        }

        if ($remaining > 0) {
            // Salta para as 17:00 do dia anterior
            $curr = strtotime('-1 day 17:00:00', strtotime(date('Y-m-d', $curr)));
            $dayCount++;
        }
    }

    return $curr;
}

function calcularPrevisaoCarga($link, $cargaid, $malotesInfo) {
    $totalLido = 0;
    $totalAlvo = 0;

    if ($malotesInfo) {
        foreach ($malotesInfo as $m) {
            $totalLido += (int)($m['qtd'] ?? 0);
            $totalAlvo += (int)($m['qtdtotal'] ?? 0);
        }
    }

    $tNow = time();
    $amostraMalotes = 5; // Quantidade de malotes recentes a considerar para a média

    // 1. Procura as datas/horas dos últimos N malotes registados nesta carga
    $stmtAmostra = $link->prepare("
        SELECT created_at 
        FROM tblmalotes 
        WHERE Carga = ? 
        ORDER BY created_at DESC 
        LIMIT ?
    ");

    if (!$stmtAmostra) {
        return "N/A";
    }

    $stmtAmostra->bind_param("ii", $cargaid, $amostraMalotes);
    $stmtAmostra->execute();
    $resAmostra = $stmtAmostra->get_result();

    $timestamps = [];
    while ($row = $resAmostra->fetch_assoc()) {
        $timestamps[] = strtotime($row['created_at']);
    }
    $stmtAmostra->close();

    $qtdAmostra = count($timestamps);

    // Amostra mínima para uma previsão minimamente fiável
    $amostraMinima = 4;

    if ($qtdAmostra < $amostraMinima) {
        return "Ainda sem previsão";
    }

    $tUltimo = $timestamps[0]; // Malote mais recente

    // 2. Calcula a média de tempo útil entre os malotes da amostra
    $tPrimeiroAmostra = end($timestamps); // Malote mais antigo do grupo recente
    $intervalos = $qtdAmostra - 1;

    $tempoTrabalhado = getWorkingSecondsBetween($tPrimeiroAmostra, $tUltimo);
    $tempoPorMalote = ($tempoTrabalhado > 0) ? ($tempoTrabalhado / $intervalos) : 60;

    // Trava de segurança contra tempos irrealistas
    if ($tempoPorMalote < 5) {
        $tempoPorMalote = 5;
    }

    // 3. Multiplica pelo total de malotes em falta
    $faltam = $totalAlvo - $totalLido;
    $tempoRestanteSegundos = $faltam * $tempoPorMalote;

    // 4. Projeta a hora de término respeitando o horário de expediente
    $pontoPartida = max($tNow, $tUltimo);
    $tFimPrevisto = addWorkingSeconds($pontoPartida, $tempoRestanteSegundos);

    // 5. Formatação visual
    $diaPrevisto = date('Y-m-d', $tFimPrevisto);
    $diaHoje = date('Y-m-d');
    $diaAmanha = date('Y-m-d', strtotime('+1 day'));

    if ($diaPrevisto === $diaHoje) {
        return "Hoje às " . date('H:i', $tFimPrevisto);
    } elseif ($diaPrevisto === $diaAmanha) {
        return "Amanhã às " . date('H:i', $tFimPrevisto);
    } else {
        return date('d/m/Y \à\s H:i', $tFimPrevisto);
    }
}

// Processar POST antes de qualquer saída HTML
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Finalizar carga
    if (isset($_POST['terminacarga'])) {
        $cargaid = filter_input(INPUT_POST, 'cargasid', FILTER_VALIDATE_INT);
        if ($cargaid) {
            $nprodid = fetchNprod($link, $cargaid);
            $carga = fetchCarga($link, $cargaid);
            $ht = $carga['HT'] ?? 0;
            $estado = ($ht == 1) ? 3 : 6;
            updateNprodState($link, $nprodid, 3);
            updateCargadState($link, $nprodid, $estado);
            
            // Executar script em background (não bloqueia o redirecionamento)
            exec("php " . __DIR__ . "/cron/auto_estado_cargas.php > /dev/null 2>&1 &");
            
            // Redirecionar usando JavaScript
            echo '<script>window.location.href = "mainmenu.php";</script>';
            exit;
        }
    }
    
    // Cancelar carga
    if (isset($_POST['savecancelcarga'])) {
        $cargaid = filter_input(INPUT_POST, 'cargasid', FILTER_VALIDATE_INT);
        if ($cargaid) {
            $nprodid = fetchNprod($link, $cargaid);
            updateNprodState($link, $nprodid, 0);
            updateCargadState($link, $nprodid, 0);
            removeMalotesFromCanceledCarga($link, $cargaid);
            
            // Redirecionar usando JavaScript
            echo '<script>window.location.href = "mainmenu.php";</script>';
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <style>
        #emprod_list li.ui-sortable-helper {
            opacity: 0.7;
            background-color: var(--superficie-2);
        }

        #emprod_list li.ui-sortable-placeholder {
            border: 2px dashed #007bff;
            background-color: var(--superficie-2);
            visibility: visible !important;
            height: auto;
            margin-bottom: 10px;
            border-radius: 5px;
        }

        .post-outer {
            cursor: grab;
        }

        .post-outer:active {
            cursor: grabbing;
        }

        @media (max-width: 768px) {
            .post-outer .row {
                flex-direction: column !important;
            }
            
            .post-outer .col-md-4,
            .post-outer .col-md-2,
            .post-outer .col.post-desc {
                width: 100% !important;
                flex: 0 0 100% !important;
                max-width: 100% !important;
                margin-bottom: 10px;
            }
            
            .post-outer .col.post-desc {
                padding-right: 0 !important;
            }
            
            .post-outer .d-flex.flex-wrap {
                flex-direction: column !important;
                align-items: stretch !important;
                gap: 10px !important;
            }
            
            .post-outer .d-flex.flex-wrap > div {
                min-width: auto !important;
                width: 100% !important;
            }
            
            .post-outer .progress {
                height: 20px !important;
            }
            
            .post-outer .button-container {
                display: flex !important;
                justify-content: flex-start !important;
                gap: 10px !important;
                margin-top: 5px !important;
            }
            
            .post-outer .post-title {
                font-size: 1rem !important;
            }
            
            .post-outer .small.mb-1 {
                font-size: 0.8rem !important;
            }
        }

        @media (max-width: 480px) {
            .post-outer .small.mb-1 {
                font-size: 0.7rem !important;
                word-break: break-word !important;
            }
            
            .post-outer .progress {
                height: 16px !important;
            }
            
            .post-outer .btn-sm {
                font-size: 0.7rem !important;
                padding: 0.25rem 0.4rem !important;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row">
            <ul class="list-unstyled" id="emprod_list">
                <?php
                $cargas = fetchEmProd($link);
                if ($cargas && $cargas->num_rows > 0) {
                    while ($row = $cargas->fetch_assoc()) {
                        $client = fetchClient($link, $row['Cliente']);
                        $malotes = fetchMalotes($link, $row['CargasID']);
                        $previsaoFim = calcularPrevisaoCarga($link, $row['CargasID'], $malotes);
                        $estadoClass = 'estado-' . $row['Estado'];
                        ?>
                        <li data-post-id="<?php echo htmlspecialchars($row['CargasID'], ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="post-outer <?php echo htmlspecialchars($estadoClass, ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="row">
                                <div class="col-md-4">
                                    <h5 class="post-title mb-0">
                                        <a href="editarcarga.php?carga=<?php echo htmlspecialchars($row['CargasID'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($row['Carga'], ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                        <?php echo htmlspecialchars(!empty($client["Abreviado"]) ? $client["Abreviado"] : ucfirst($client["Nome"]), ENT_QUOTES, 'UTF-8'); ?>
                                        <?php 
                                        if (isset($row['Certificado']) && $row['Certificado'] > 0 && $row['Certificado'] != 1) {
                                            echo getCertificacaoHtml($row['Certificado'], 'badge');
                                        }
                                        ?>
                                    </h5>
                                    <!-- Exibição da previsão de término -->
                                    <div class="small text-muted mt-1" style="font-size: 0.8rem;">
                                        <i class="bi bi-clock-history"></i> Prev. Fim: <strong><?php echo htmlspecialchars($previsaoFim, ENT_QUOTES, 'UTF-8'); ?></strong>
                                    </div>
                                </div>
                                
                                <div class="col post-desc pe-0">
                                    <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
                                        <?php
                                        if ($malotes) {
                                            foreach ($malotes as $malote) {
                                                $qtd = (int) $malote['qtd'];
                                                $qtdtotal = (int) $malote['qtdtotal'];
                                                $medida = htmlspecialchars($malote['Medida_Part'], ENT_QUOTES, 'UTF-8');
                                                $qualidades = htmlspecialchars($malote['qualidades'] ?? '', ENT_QUOTES, 'UTF-8');
                                                
                                                $percent = $qtdtotal > 0 ? round(($qtd / $qtdtotal) * 100) : 0;
                                                ?>
                                                <div style="flex: 1; min-width: 120px;">
                                                    <div class="small mb-1" style="font-size: 0.75rem;">
                                                        <?php echo $qtd . '/' . $qtdtotal . ' - ' . $medida . ' ' . $qualidades; ?>
                                                    </div>
                                                    <div class="progress" style="height: 16px;">
                                                        <div class="progress-bar bg-success" role="progressbar" 
                                                            style="width: <?php echo $percent; ?>%; font-size: 0.7rem;" 
                                                            aria-valuenow="<?php echo $percent; ?>" 
                                                            aria-valuemin="0" 
                                                            aria-valuemax="100">
                                                            <?php echo $percent; ?>%
                                                        </div>
                                                    </div>
                                                </div>
                                                <?php
                                            }
                                        }
                                        ?>
                                    </div>
                                </div>
                                
                                <div class="col-md-2 button-container">
                                    <?php if ($row['Nprod']): ?>
                                        <a href="editarnprod.php?nprod=<?php echo htmlspecialchars($row['Nprod'], ENT_QUOTES, 'UTF-8'); ?>" 
                                        class="btn-sm btn-outline-secondary bi bi-file-text" 
                                        title="Abrir Nota de Produção"></a>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-sm btn-outline-success"
                                            data-bs-toggle="modal" data-bs-target="#cargacompleta" 
                                            data-cargasid="<?php echo htmlspecialchars($row['CargasID'], ENT_QUOTES, 'UTF-8'); ?>" 
                                            title="Carga Completa">
                                        <i class="bi bi-truck-flatbed"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger" 
                                            data-bs-toggle="modal" data-bs-target="#cancelcarga" 
                                            data-cargasid="<?php echo htmlspecialchars($row['CargasID'], ENT_QUOTES, 'UTF-8'); ?>" 
                                            title="Cancelar Carga">
                                        <i class="bi bi-x-octagon"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        </li>
                        <?php
                    }
                } else {
                    ?>
                    <div class="alert alert-danger" role="alert">
                        <i class="fa fa-fw fa-times-circle"></i>
                        <strong>Nota!</strong> <span class="warning-message">A Lista está vazia.</span>
                    </div>
                    <?php
                }
                ?>
            </ul>
        </div>
    </div>

    <!-- Complete Carga Modal -->
    <div class="modal fade" id="cargacompleta" tabindex="-1" aria-labelledby="CargaCompletaLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="">
                    <input type="hidden" name="cargasid" id="modal_carga_completa">
                    <div class="modal-header">
                        <h5 class="modal-title" id="CargaCompletaLabel">Confirmar Estado</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>Tem a certeza de que a carga está completa?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" name="terminacarga" class="btn btn-primary">Confirmar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Cancel Carga Modal -->
    <div class="modal fade" id="cancelcarga" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="">
                    <input type="hidden" name="cargasid" id="modal_cancel_cargasid">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title">Confirmar Cancelamento</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p><strong>Tem certeza que deseja CANCELAR esta carga?</strong></p>
                        <div class="alert alert-danger">
                            <strong>⚠️ Atenção:</strong> Esta ação é irreversível e irá:
                            <ul>
                                <li>Remover todos os malotes associados a esta carga</li>
                                <li>Cancelar a Nota de Produção associada</li>
                                <li>Limpar os dados da carga</li>
                            </ul>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Voltar</button>
                        <button type="submit" name="savecancelcarga" class="btn btn-danger">Confirmar Cancelamento</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function(){
            // Inicializar sortable para as cargas em produção
            $("#emprod_list").sortable({
                placeholder: "ui-state-placeholder",
                update: function(event, ui)
                {
                    var post_order_ids = new Array();
                    $('#emprod_list li').each(function(){
                        post_order_ids.push($(this).data("post-id"));
                    });
                    $.ajax({
                        url:"update_emprod.php",
                        method:"POST",
                        data:{post_order_ids:post_order_ids},
                        success:function(data)
                        {
                            if(data){
                                $(".alert-danger").hide();
                                $(".alert-success").fadeIn().delay(2000).fadeOut();
                            }else{
                                $(".alert-success").hide();
                                $(".alert-danger").fadeIn().delay(2000).fadeOut();
                            }
                        },
                        error: function() {
                            $(".alert-success").hide();
                            $(".alert-danger").fadeIn().delay(2000).fadeOut();
                        }
                    });
                }
            });
            
            // Modais existentes
            $('#cargacompleta').on('show.bs.modal', function(event) {
                let cargaid = $(event.relatedTarget).data('cargasid');
                $('#modal_carga_completa').val(cargaid);
            });

            $('#cancelcarga').on('show.bs.modal', function(event) {
                let cargaid = $(event.relatedTarget).data('cargasid');
                $('#modal_cancel_cargasid').val(cargaid);
            });
        });
    </script>
</body>
</html>