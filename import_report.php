<?php
require_once "config.php";
checkAuth();

date_default_timezone_set('Europe/Lisbon');
$data_relatorio = isset($_GET['data']) ? $_GET['data'] : date('Y-m-d');

function formatarDataParaExibicao($data) {
    return date('d/m/Y', strtotime($data));
}

try {
    // Preparar as datas para consulta
    $data_inicio = $data_relatorio . 'T00:00:00.000Z';
    $data_fim = $data_relatorio . 'T23:59:59.999Z';
    
    // Obter todos os malotes do dia
    $sql = "SELECT 
                maloteid,
                created_at as data_comunicacao_iso,
                Estado,
                part_num, part_length, part_width, part_thick, part_qual,
                trav_num, trav_length, trav_width, trav_thick, trav_qual,
                fabrica, linha
            FROM tblmalotes 
            WHERE created_at BETWEEN ? AND ?
            ORDER BY created_at";
    
    $stmt = $linknet->prepare($sql);
    $stmt->bind_param("ss", $data_inicio, $data_fim);
    $stmt->execute();
    $result = $stmt->get_result();
    
    // Arrays para armazenar os malotes
    $malotes_ativos = [];
    $malotes_cancelados = [];
    $todos_malotes = [];
    
    while ($row = $result->fetch_assoc()) {
        $todos_malotes[] = $row;
        
        if ($row['Estado'] == 1) {
            $malotes_ativos[] = $row;
        } elseif ($row['Estado'] == -1) {
            $malotes_cancelados[] = $row;
        }
    }
    
    $stmt->close();
    
    // Analisar correspondências
    $malotes_sem_correspondencia = [];
    $pares_correspondentes = [];
    
    // Função para comparar se dois malotes têm as mesmas medidas
    function temMesmasMedidas($malote1, $malote2) {
        return $malote1['part_num'] == $malote2['part_num'] &&
               $malote1['part_length'] == $malote2['part_length'] &&
               $malote1['part_width'] == $malote2['part_width'] &&
               $malote1['part_thick'] == $malote2['part_thick'] &&
               $malote1['part_qual'] == $malote2['part_qual'] &&
               $malote1['trav_num'] == $malote2['trav_num'] &&
               $malote1['trav_length'] == $malote2['trav_length'] &&
               $malote1['trav_width'] == $malote2['trav_width'] &&
               $malote1['trav_thick'] == $malote2['trav_thick'] &&
               $malote1['trav_qual'] == $malote2['trav_qual'];
    }
    
    // Verificar malotes ativos sem cancelamento correspondente
    foreach ($malotes_ativos as $ativo) {
        $encontrou_correspondente = false;
        
        foreach ($malotes_cancelados as $key => $cancelado) {
            if (temMesmasMedidas($ativo, $cancelado)) {
                $pares_correspondentes[] = [
                    'ativo' => $ativo,
                    'cancelado' => $cancelado,
                    'tempo_entre' => strtotime($cancelado['data_comunicacao_iso']) - strtotime($ativo['data_comunicacao_iso'])
                ];
                unset($malotes_cancelados[$key]);
                $encontrou_correspondente = true;
                break;
            }
        }
        
        if (!$encontrou_correspondente) {
            $malotes_sem_correspondencia[] = [
                'malote' => $ativo,
                'tipo' => 'ativo_sem_cancelamento'
            ];
        }
    }
    
    // Os cancelamentos restantes não têm ativo correspondente
    foreach ($malotes_cancelados as $cancelado) {
        $malotes_sem_correspondencia[] = [
            'malote' => $cancelado,
            'tipo' => 'cancelamento_sem_ativo'
        ];
    }
    
} catch (Exception $e) {
    $erro = "Erro ao gerar relatório: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <title>Análise de Correspondência de Malotes</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            line-height: 1.6;
        }
        h1, h2 {
            color: var(--texto);
            border-bottom: 2px solid #333;
            padding-bottom: 10px;
        }
        .data-selecao {
            margin: 20px 0;
            padding: 10px;
            background-color: var(--superficie-2);
            border-radius: 5px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            border: 1px solid var(--borda);
            padding: 8px;
            text-align: left;
        }
        th {
            background-color: var(--superficie-2);
        }
        tr:nth-child(even) {
            background-color: #f9f9f9;
        }
        .resumo {
            margin-top: 20px;
            padding: 15px;
            background-color: #e9ffe9;
            border-radius: 5px;
        }
        .erro {
            color: red;
            font-weight: bold;
        }
        .alerta {
            color: #ff8c00;
            font-weight: bold;
        }
        .sucesso {
            color: green;
            font-weight: bold;
        }
        .info-iso {
            font-size: 0.8em;
            color: var(--texto-suave);
        }
        .detalhes-correspondencia {
            background-color: var(--tema-suave);
            margin: 10px 0;
            padding: 10px;
            border-radius: 5px;
        }
        .medidas {
            font-family: monospace;
            background-color: var(--superficie-2);
            padding: 2px 5px;
            border-radius: 3px;
        }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>
    <h1>Análise de Correspondência de Malotes</h1>
    
    <div class="data-selecao">
        <form class="row g-3" method="GET">
            <div class="col-auto">
                <label for="data" class="visually-hidden">Email</label>
                <input type="text" readonly="" class="form-control-plaintext" id="data" value="Selecione a data:">
            </div>
            <div class="col-auto">
                <label for="data" class="visually-hidden">Data</label>
                <input type="date" class="form-control" id="data" name="data" value="<?= htmlspecialchars($data_relatorio) ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary mb-3">Filtrar</button>
            </div>
        </form>
    </div>
    
    <?php if (isset($erro)): ?>
        <div class="erro"><?= $erro ?></div>
    <?php else: ?>
        <h2>Relatório para <?= formatarDataParaExibicao($data_relatorio) ?></h2>
        
        <div class="resumo">
            <h3>Resumo Estatístico</h3>
            <p><strong>Total de Malotes:</strong> <?= count($todos_malotes) ?></p>
            <p><strong>Malotes Ativos (Estado = 1):</strong> <?= count($malotes_ativos) ?></p>
            <p><strong>Malotes Cancelados (Estado = -1):</strong> <?= count($malotes_cancelados) ?></p>
            <p><strong>Pares Correspondentes:</strong> <?= count($pares_correspondentes) ?></p>
            <p><strong>Malotes sem Correspondência:</strong> <?= count($malotes_sem_correspondencia) ?></p>
        </div>
        
        <h2>Malotes sem Correspondência</h2>
        <?php if (empty($malotes_sem_correspondencia)): ?>
            <p class="sucesso">✔ Todos os malotes têm correspondência adequada!</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Tipo</th>
                        <th>ID</th>
                        <th>Estado</th>
                        <th>Data/Hora</th>
                        <th>Medidas</th>
                        <th>Fábrica/Linha</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($malotes_sem_correspondencia as $item): 
                        $m = $item['malote'];
                    ?>
                        <tr>
                            <td>
                                <?php if ($item['tipo'] == 'ativo_sem_cancelamento'): ?>
                                    <span class="alerta">Ativo sem Cancelamento</span>
                                <?php else: ?>
                                    <span class="alerta">Cancelamento sem Ativo</span>
                                <?php endif; ?>
                            </td>
                            <td><?= $m['maloteid'] ?></td>
                            <td><?= $m['Estado'] ?></td>
                            <td>
                                <?= date('H:i:s', strtotime($m['data_comunicacao_iso'])) ?>
                                <div class="info-iso"><?= $m['data_comunicacao_iso'] ?></div>
                            </td>
                            <td class="medidas">
                                <strong>Parte:</strong> <?= $m['part_num'] ?>p <?= $m['part_length'] ?>X<?= $m['part_width'] ?>X<?= $m['part_thick'] ?> <?= $m['part_qual'] ?>ª<br>
                                <?php if ($m['trav_num'] > 0): ?>
                                    <strong>Trave:</strong> <?= $m['trav_num'] ?>p <?= $m['trav_length'] ?>X<?= $m['trav_width'] ?>X<?= $m['trav_thick'] ?> <?= $m['trav_qual'] ?>ª
                                <?php endif; ?>
                            </td>
                            <td><?= $m['fabrica'] ?> / <?= $m['linha'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        
        <h2>Pares Correspondentes</h2>
        <?php if (empty($pares_correspondentes)): ?>
            <p>Nenhum par correspondente encontrado.</p>
        <?php else: ?>
            <p>Mostrando <?= count($pares_correspondentes) ?> pares correspondentes:</p>
            <?php foreach ($pares_correspondentes as $par): 
                $a = $par['ativo'];
                $c = $par['cancelado'];
            ?>
                <div class="detalhes-correspondencia">
                    <p><strong>Par Correspondente:</strong></p>
                    <p>✅ Ativo (ID: <?= $a['maloteid'] ?>) criado em <?= date('H:i:s', strtotime($a['data_comunicacao_iso'])) ?>
                        <span class="info-iso"><?= $a['data_comunicacao_iso'] ?></span>
                    </p>
                    <p>❌ Cancelamento (ID: <?= $c['maloteid'] ?>) em <?= date('H:i:s', strtotime($c['data_comunicacao_iso'])) ?>
                        <span class="info-iso"><?= $c['data_comunicacao_iso'] ?></span>
                    </p>
                    <p><strong>Tempo entre criação e cancelamento:</strong> <?= round($par['tempo_entre']/60, 1) ?> minutos</p>
                    <p class="medidas">
                        <strong>Medidas correspondentes:</strong><br>
                        <strong>Parte:</strong> <?= $a['part_num'] ?>p <?= $a['part_length'] ?>X<?= $a['part_width'] ?>X<?= $a['part_thick'] ?> <?= $a['part_qual'] ?>ª<br>
                        <?php if ($a['trav_num'] > 0): ?>
                            <strong>Trave:</strong> <?= $a['trav_num'] ?>p <?= $a['trav_length'] ?>X<?= $a['trav_width'] ?>X<?= $a['trav_thick'] ?> <?= $a['trav_qual'] ?>ª
                        <?php endif; ?>
                    </p>
                    <p><strong>Fábrica/Linha:</strong> <?= $a['fabrica'] ?> / <?= $a['linha'] ?></p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
        
    <?php endif; ?>
</body>
</html>

<?php
if (isset($linknet)) $linknet->close();
if (isset($link)) $link->close();
?>