<?php
require_once "config.php";
require_once "security_helpers.php";
checkAuth();

// ============================================================================
// 2. PROCESSAR FORMULÁRIOS POST (SALDO INICIAL, ACERTO MANUAL, ANULAR)
// ============================================================================
$materiaisValidos = ['rolaria', 'serrim', 'estilha', 'casca'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verificarCSRF();
    $username = $_SESSION['username'] ?? 'Sistema';
    $agora    = date('Y-m-d H:i:s.v');

    if ($_POST['action'] === 'definir_saldo_inicial') {
        $material   = $_POST['material'] ?? '';
        $dataCorte  = validarData($_POST['data_registo'] ?? '', date('Y-m-d'));
        $quantidade = isset($_POST['quantidade']) ? floatval(str_replace(',', '.', $_POST['quantidade'])) : 0.0;
        $obs        = trim($_POST['observacao'] ?? 'Definição de saldo inicial');

        if (in_array($material, $materiaisValidos, true) && $quantidade >= 0) {
            // Soft-delete: Anula (Estado = 0) o saldo inicial ativo anterior deste material, mantendo histórico
            $link->begin_transaction();
            try {
                $stmtCancel = $link->prepare("UPDATE tblinventario_acertos 
                                              SET Estado = 0, Canceled_by = ?, Canceled_at = ? 
                                              WHERE Material = ? AND Tipo = 'saldo_inicial' AND Estado = 1");
                $stmtCancel->bind_param("sss", $username, $agora, $material);
                $stmtCancel->execute();
                $stmtCancel->close();

                $stmtIns = $link->prepare("INSERT INTO tblinventario_acertos (Material, Tipo, DataRegisto, Quantidade, Observacao, Estado, Created_by, Created_at) 
                                           VALUES (?, 'saldo_inicial', ?, ?, ?, 1, ?, ?)");
                $stmtIns->bind_param("ssdsss", $material, $dataCorte, $quantidade, $obs, $username, $agora);
                $stmtIns->execute();
                $stmtIns->close();

                $link->commit();
                setFlashMessage("Saldo inicial de " . ucfirst($material) . " definido para " . number_format($quantidade, 3, ',', '.') . " m³ a partir de " . date('d/m/Y', strtotime($dataCorte)) . ".", "success");
            } catch (Exception $e) {
                $link->rollback();
                error_log("Erro ao definir saldo inicial: " . $e->getMessage());
                setFlashMessage("Erro ao gravar o saldo inicial.", "danger");
            }
        } else {
            setFlashMessage("Dados inválidos. Verifique o material e garanta que o saldo inicial não é negativo.", "danger");
        }

        header("Location: inventario.php");
        exit;

    } elseif ($_POST['action'] === 'acerto_manual') {
        $material   = $_POST['material'] ?? '';
        $dataAcerto = validarData($_POST['data_registo'] ?? '', date('Y-m-d'));
        $modoAcerto = $_POST['modo_acerto'] ?? 'diferenca';
        $valorInput = isset($_POST['quantidade']) ? floatval(str_replace(',', '.', $_POST['quantidade'])) : 0.0;
        $obs        = trim($_POST['observacao'] ?? '');

        if (!in_array($material, $materiaisValidos, true)) {
            setFlashMessage("Material inválido.", "danger");
            header("Location: inventario.php");
            exit;
        }

        $diferenca = $valorInput;
        if ($modoAcerto === 'contagem_real') {
            if ($valorInput < 0) {
                setFlashMessage("A contagem física real não pode ser negativa.", "danger");
                header("Location: inventario.php");
                exit;
            }
            $inventarioAtual = calcularInventarioCompleto($link);
            $saldoTeoricoAtual = $inventarioAtual[$material]['saldo_atual'];
            $diferenca = round($valorInput - $saldoTeoricoAtual, 3);
            $obs = (!empty($obs) ? $obs . " | " : "") . "Contagem física: " . number_format($valorInput, 3, ',', '.') . " m³";
        }

        if (abs($diferenca) > 0.0001) {
            $stmt = $link->prepare("INSERT INTO tblinventario_acertos (Material, Tipo, DataRegisto, Quantidade, Observacao, Estado, Created_by, Created_at) 
                                    VALUES (?, 'acerto_manual', ?, ?, ?, 1, ?, ?)");
            $stmt->bind_param("ssdsss", $material, $dataAcerto, $diferenca, $obs, $username, $agora);
            if ($stmt->execute()) {
                $sinal = $diferenca > 0 ? '+' : '';
                setFlashMessage("Acerto manual registado em " . ucfirst($material) . " (" . $sinal . number_format($diferenca, 3, ',', '.') . " m³).", "success");
            } else {
                error_log("Erro ao gravar acerto manual: " . $stmt->error);
                setFlashMessage("Erro ao gravar o acerto manual.", "danger");
            }
            $stmt->close();
        } else {
            setFlashMessage("Nenhuma diferença a registar (o valor já coincide com o saldo atual).", "warning");
        }

        header("Location: inventario.php");
        exit;

    } elseif ($_POST['action'] === 'anular_acerto' && isset($_POST['acerto_id'])) {
        $acertoId = intval($_POST['acerto_id']);
        if ($acertoId > 0) {
            // Soft-delete: Estado = 0 com Canceled_by e Canceled_at
            $stmt = $link->prepare("UPDATE tblinventario_acertos 
                                    SET Estado = 0, Canceled_by = ?, Canceled_at = ? 
                                    WHERE AcertoID = ? AND Estado = 1");
            $stmt->bind_param("ssi", $username, $agora, $acertoId);
            if ($stmt->execute()) {
                setFlashMessage("Registo de saldo/acerto anulado com sucesso e inventário recalculado.", "success");
            } else {
                error_log("Erro ao anular registo de inventário: " . $stmt->error);
                setFlashMessage("Erro ao anular o registo.", "danger");
            }
            $stmt->close();
        }

        header("Location: inventario.php");
        exit;
    }
}

// ============================================================================
// 3. FUNÇÕES DE CÁLCULO DO INVENTÁRIO
// ============================================================================

/**
 * Obtém o saldo inicial ativo (Estado = 1) e a soma dos acertos manuais ativos
 * a partir da data de corte de cada material.
 */
function getSaldosEAcertosManuais(mysqli $link): array {
    $dados = [];
    $materiais = ['rolaria', 'serrim', 'estilha', 'casca'];

    foreach ($materiais as $mat) {
        $dados[$mat] = [
            'tem_saldo_inicial' => false,
            'data_corte'        => '1970-01-01',
            'saldo_inicial'     => 0.0,
            'acertos_manuais'   => 0.0,
        ];

        // Buscar o saldo inicial ativo (Estado = 1) mais recente deste material
        $stmtInit = $link->prepare("SELECT DataRegisto, Quantidade 
                                    FROM tblinventario_acertos 
                                    WHERE Material = ? AND Tipo = 'saldo_inicial' AND Estado = 1 
                                    ORDER BY DataRegisto DESC, AcertoID DESC LIMIT 1");
        $stmtInit->bind_param("s", $mat);
        $stmtInit->execute();
        if ($rowInit = $stmtInit->get_result()->fetch_assoc()) {
            $dados[$mat]['tem_saldo_inicial'] = true;
            $dados[$mat]['data_corte']        = $rowInit['DataRegisto'];
            $dados[$mat]['saldo_inicial']     = floatval($rowInit['Quantidade']);
        }
        $stmtInit->close();

        // Somar todos os acertos manuais ativos (Estado = 1) desde a data de corte
        $stmtAc = $link->prepare("SELECT SUM(Quantidade) AS TotalAcertos 
                                  FROM tblinventario_acertos 
                                  WHERE Material = ? AND Tipo = 'acerto_manual' AND Estado = 1 AND DataRegisto >= ?");
        $stmtAc->bind_param("ss", $mat, $dados[$mat]['data_corte']);
        $stmtAc->execute();
        if ($rowAc = $stmtAc->get_result()->fetch_assoc()) {
            $dados[$mat]['acertos_manuais'] = floatval($rowAc['TotalAcertos']);
        }
        $stmtAc->close();
    }

    return $dados;
}

/**
 * Calcula as saídas/vendas registadas em tblvendas para Serrim, Estilha e Casca
 * a partir da respetiva data de corte de cada material.
 */
function getSaidasSubprodutos(mysqli $link, array $datasCorte): array {
    $saidas = [
        'serrim'  => 0.0,
        'estilha' => 0.0,
        'casca'   => 0.0
    ];

    $sql = "SELECT p.Nome AS NomeProduto, v.DataVenda AS DataMov, SUM(IFNULL(v.Volume, 0)) AS TotalSaida
            FROM tblvendas v
            LEFT JOIN tblprodutos p ON v.ProdutoID = p.ProdutoID
            WHERE v.Estado != 0
            GROUP BY p.Nome, v.DataVenda";

    $res = $link->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $nome = mb_strtolower(trim($row['NomeProduto'] ?? ''), 'UTF-8');
            $dataMov = substr($row['DataMov'] ?? '1970-01-01', 0, 10);
            $qtd = floatval($row['TotalSaida']);

            if (strpos($nome, 'serrim') !== false && $dataMov >= $datasCorte['serrim']) {
                $saidas['serrim'] += $qtd;
            } elseif (strpos($nome, 'estilha') !== false && $dataMov >= $datasCorte['estilha']) {
                $saidas['estilha'] += $qtd;
            } elseif (strpos($nome, 'casca') !== false && $dataMov >= $datasCorte['casca']) {
                $saidas['casca'] += $qtd;
            }
        }
        $res->free();
    }

    return $saidas;
}

/**
 * Calcula o inventário completo de Rolaria, Serrim, Estilha e Casca.
 */
function calcularInventarioCompleto(mysqli $link): array {
    $manuais = getSaldosEAcertosManuais($link);

    // 1. ENTRADAS DE ROLARIA (tblrolaria.Tonelada) desde a data de corte da rolaria
    // Nota: Tonelada é varchar(20) na BD e pode conter vírgula como separador decimal
    $entradasRolaria = 0.0;
    $stmtRol = $link->prepare("SELECT SUM(CAST(REPLACE(IFNULL(NULLIF(Tonelada, ''), '0'), ',', '.') AS DECIMAL(12,3))) AS TotalVolume FROM tblrolaria WHERE Estado = '1' AND Data >= ?");
    $stmtRol->bind_param("s", $manuais['rolaria']['data_corte']);
    $stmtRol->execute();
    if ($rowRol = $stmtRol->get_result()->fetch_assoc()) {
        $entradasRolaria = floatval($rowRol['TotalVolume']);
    }
    $stmtRol->close();

    // 2. PRODUÇÃO DE MADEIRA SERRADA -> CONSUMO DE ROLARIA E GERAÇÃO DE SERRIM / ESTILHA
    // Carregar fatores de conversão históricos
    $fatores = [];
    $resFator = $link->query("SELECT DataInicio, Madeira, Serrim, Estilha FROM tblconversao ORDER BY DataInicio DESC");
    if ($resFator) {
        while ($rf = $resFator->fetch_assoc()) {
            $fatores[] = $rf;
        }
        $resFator->free();
    }
    $fatorFallback = !empty($fatores) ? end($fatores) : null;

    // Buscar a data de corte mais antiga entre rolaria, serrim e estilha para otimizar a query
    $dataMinimaProd = min($manuais['rolaria']['data_corte'], $manuais['serrim']['data_corte'], $manuais['estilha']['data_corte']);
    $dataMinimaProdDT = $dataMinimaProd . ' 00:00:00';

    $rolariaConsumida = 0.0;
    $serrimGerado     = 0.0;
    $estilhaGerada    = 0.0;

    $sqlProd = "SELECT 
                    DATE(created_at) AS data_prod,
                    SUM(
                        (IFNULL(Part_length, 0) * IFNULL(Part_width, 0) * IFNULL(Part_thick, 0) * IFNULL(Part_num, 0)) +
                        (IFNULL(Trav_length, 0) * IFNULL(Trav_width, 0) * IFNULL(Trav_thick, 0) * IFNULL(Trav_num, 0))
                    ) / 1000000000 AS m3_produzido
                FROM tblmalotes
                WHERE Estado != 0 AND created_at >= ?
                GROUP BY DATE(created_at)";
    $stmtProd = $link->prepare($sqlProd);
    $stmtProd->bind_param("s", $dataMinimaProdDT);
    $stmtProd->execute();
    $resProd = $stmtProd->get_result();

    while ($rowP = $resProd->fetch_assoc()) {
        $dataP = $rowP['data_prod'];
        $m3Prod = floatval($rowP['m3_produzido']);

        $fatorAplicavel = $fatorFallback;
        foreach ($fatores as $f) {
            if ($f['DataInicio'] <= $dataP) {
                $fatorAplicavel = $f;
                break;
            }
        }

        if ($fatorAplicavel && floatval($fatorAplicavel['Madeira']) > 0) {
            $rolDia = $m3Prod / floatval($fatorAplicavel['Madeira']);

            if ($dataP >= $manuais['rolaria']['data_corte']) {
                $rolariaConsumida += $rolDia;
            }
            if ($dataP >= $manuais['serrim']['data_corte']) {
                $serrimGerado += $rolDia * floatval($fatorAplicavel['Serrim']);
            }
            if ($dataP >= $manuais['estilha']['data_corte']) {
                $estilhaGerada += $rolDia * floatval($fatorAplicavel['Estilha']);
            }
        }
    }
    $stmtProd->close();

    // 3. CASCA PRODUZIDA (tblcasca) desde a data de corte da casca
    $cascaGerada = 0.0;
    $stmtCasca = $link->prepare("SELECT SUM(IFNULL(volume_casca, 0)) AS TotalCasca FROM tblcasca WHERE data_registo >= ?");
    $stmtCasca->bind_param("s", $manuais['casca']['data_corte']);
    $stmtCasca->execute();
    if ($rowCasca = $stmtCasca->get_result()->fetch_assoc()) {
        $cascaGerada = floatval($rowCasca['TotalCasca']);
    }
    $stmtCasca->close();

    // 4. SAÍDAS / VENDAS DE SUBPRODUTOS (tblvendas)
    $datasCorte = [
        'serrim'  => $manuais['serrim']['data_corte'],
        'estilha' => $manuais['estilha']['data_corte'],
        'casca'   => $manuais['casca']['data_corte'],
    ];
    $saidasSubprodutos = getSaidasSubprodutos($link, $datasCorte);

    // 5. CONSOLIDAR SALDOS FINAIS
    $resultado = [
        'rolaria' => [
            'nome'              => 'Rolaria',
            'icone'             => '🪵',
            'cor'               => '#2c3e50',
            'tem_saldo_inicial' => $manuais['rolaria']['tem_saldo_inicial'],
            'data_corte'        => $manuais['rolaria']['data_corte'],
            'saldo_inicial'     => $manuais['rolaria']['saldo_inicial'],
            'entradas'          => $entradasRolaria,
            'saidas'            => $rolariaConsumida,
            'acertos'           => $manuais['rolaria']['acertos_manuais'],
            'saldo_atual'       => $manuais['rolaria']['saldo_inicial'] + $entradasRolaria - $rolariaConsumida + $manuais['rolaria']['acertos_manuais'],
            'label_entradas'    => 'Entradas (Compras)',
            'label_saidas'      => 'Consumida (Produção)'
        ],
        'serrim' => [
            'nome'              => 'Serrim',
            'icone'             => '🪚',
            'cor'               => '#d39e00',
            'tem_saldo_inicial' => $manuais['serrim']['tem_saldo_inicial'],
            'data_corte'        => $manuais['serrim']['data_corte'],
            'saldo_inicial'     => $manuais['serrim']['saldo_inicial'],
            'entradas'          => $serrimGerado,
            'saidas'            => $saidasSubprodutos['serrim'],
            'acertos'           => $manuais['serrim']['acertos_manuais'],
            'saldo_atual'       => $manuais['serrim']['saldo_inicial'] + $serrimGerado - $saidasSubprodutos['serrim'] + $manuais['serrim']['acertos_manuais'],
            'label_entradas'    => 'Gerado (Produção)',
            'label_saidas'      => 'Vendas / Saídas'
        ],
        'estilha' => [
            'nome'              => 'Estilha',
            'icone'             => '🪓',
            'cor'               => '#28a745',
            'tem_saldo_inicial' => $manuais['estilha']['tem_saldo_inicial'],
            'data_corte'        => $manuais['estilha']['data_corte'],
            'saldo_inicial'     => $manuais['estilha']['saldo_inicial'],
            'entradas'          => $estilhaGerada,
            'saidas'            => $saidasSubprodutos['estilha'],
            'acertos'           => $manuais['estilha']['acertos_manuais'],
            'saldo_atual'       => $manuais['estilha']['saldo_inicial'] + $estilhaGerada - $saidasSubprodutos['estilha'] + $manuais['estilha']['acertos_manuais'],
            'label_entradas'    => 'Gerada (Produção)',
            'label_saidas'      => 'Vendas / Saídas'
        ],
        'casca' => [
            'nome'              => 'Casca',
            'icone'             => '🌲',
            'cor'               => '#17a2b8',
            'tem_saldo_inicial' => $manuais['casca']['tem_saldo_inicial'],
            'data_corte'        => $manuais['casca']['data_corte'],
            'saldo_inicial'     => $manuais['casca']['saldo_inicial'],
            'entradas'          => $cascaGerada,
            'saidas'            => $saidasSubprodutos['casca'],
            'acertos'           => $manuais['casca']['acertos_manuais'],
            'saldo_atual'       => $manuais['casca']['saldo_inicial'] + $cascaGerada - $saidasSubprodutos['casca'] + $manuais['casca']['acertos_manuais'],
            'label_entradas'    => 'Gerada (Descasque)',
            'label_saidas'      => 'Vendas / Saídas'
        ]
    ];

    return $resultado;
}

// ============================================================================
// 4. OBTER DADOS PARA EXIBIÇÃO
// ============================================================================
$flash = getFlashMessage();
$mensagem = $flash['texto'] ?? '';
$tipoMensagem = $flash['tipo'] ?? '';

$inventario = calcularInventarioCompleto($link);

// Histórico de saldos iniciais e acertos manuais (mostra ativos e anulados para auditoria)
$historicoAcertos = [];
$resHist = $link->query("SELECT * FROM tblinventario_acertos ORDER BY Estado DESC, DataRegisto DESC, AcertoID DESC LIMIT 50");
if ($resHist) {
    while ($rh = $resHist->fetch_assoc()) {
        $historicoAcertos[] = $rh;
    }
    $resHist->free();
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <title>Inventário — Rolaria e Subprodutos</title>
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #3498db;
            --success: #28a745;
            --danger: #dc3545;
            --warning: #ffc107;
            --info: #17a2b8;
        }

        * { box-sizing: border-box; }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--fundo);
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 3px solid var(--secondary);
        }

        .page-header h1 {
            color: var(--primary);
            margin: 0;
            font-size: 28px;
        }

        .header-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .alert {
            padding: 12px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 600;
            font-size: 14px;
        }
        .alert-success { background: #d4edda; color: #155724; border-left: 4px solid var(--success); }
        .alert-danger  { background: #f8d7da; color: #721c24; border-left: 4px solid var(--danger); }
        .alert-warning { background: #fff3cd; color: #856404; border-left: 4px solid var(--warning); }

        /* Cards de Inventário */
        .inv-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(290px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .inv-card {
            background: var(--superficie);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.07);
            border-top: 5px solid var(--primary);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.2s;
        }

        .inv-card:hover {
            transform: translateY(-3px);
        }

        .inv-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--borda);
        }

        .inv-card-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--primary);
        }

        .inv-card-badge {
            font-size: 11px;
            padding: 3px 9px;
            border-radius: 12px;
            background: var(--superficie-2);
            color: var(--texto-suave);
            font-weight: 600;
        }

        .inv-saldo-box {
            background: var(--superficie-2);
            border-radius: 8px;
            padding: 14px;
            text-align: center;
            margin-bottom: 15px;
        }

        .inv-saldo-label {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--texto-suave);
            font-weight: 700;
        }

        .inv-saldo-valor {
            font-size: 30px;
            font-weight: 800;
            margin-top: 4px;
        }

        .saldo-positivo { color: var(--success); }
        .saldo-negativo { color: var(--danger); }

        .inv-detalhes {
            font-size: 13px;
            display: flex;
            flex-direction: column;
            gap: 7px;
            margin-bottom: 15px;
        }

        .inv-linha {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-bottom: 5px;
            border-bottom: 1px dashed var(--borda);
        }

        .inv-linha:last-child {
            border-bottom: none;
        }

        .inv-card-footer {
            display: flex;
            gap: 8px;
            padding-top: 10px;
            border-top: 1px solid var(--borda);
        }

        .btn-card {
            flex: 1;
            padding: 8px 10px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            text-align: center;
            transition: opacity 0.2s;
        }
        .btn-card:hover { opacity: 0.88; }
        .btn-acerto { background: var(--secondary); color: white; }
        .btn-inicial { background: var(--superficie-2); color: var(--primary); border: 1px solid var(--borda); }

        .btn-top {
            padding: 10px 18px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 14px;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-top-primary { background: var(--secondary); color: white; }
        .btn-top-dark { background: var(--primary); color: white; }

        /* Secção de Tabela */
        .section {
            background: var(--superficie);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
        }

        .section-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f0f0f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        .table-responsive { overflow-x: auto; }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        table th {
            background: var(--primary);
            color: white;
            padding: 10px 12px;
            text-align: center;
            font-weight: 600;
            white-space: nowrap;
        }

        table td {
            padding: 9px 12px;
            text-align: center;
            border-bottom: 1px solid var(--borda);
        }

        table tr:hover td { background: var(--superficie-2); }

        .badge-tipo {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }
        .badge-inicial { background: #e2e8f0; color: #1e293b; }
        .badge-acerto  { background: #dbeafe; color: #1e40af; }
        .badge-anulado { background: #f8d7da; color: #721c24; }

        tr.registo-anulado td {
            opacity: 0.55;
            text-decoration: line-through;
        }
        tr.registo-anulado td.no-strike {
            text-decoration: none;
        }

        .btn-danger-sm {
            background: var(--danger);
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }

        /* Modais */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.55);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            padding: 15px;
        }
        .modal-overlay.active { display: flex; }

        .modal-box {
            background: var(--superficie, #ffffff);
            border-radius: 10px;
            width: 100%;
            max-width: 500px;
            padding: 24px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-bottom: 12px;
            margin-bottom: 18px;
            border-bottom: 2px solid #f0f0f0;
        }
        .modal-header h3 { margin: 0; font-size: 19px; color: var(--primary); }
        .modal-close { background: none; border: none; font-size: 24px; color: #888; cursor: pointer; }

        .form-group { margin-bottom: 14px; }
        .form-group label {
            display: block;
            font-weight: 600;
            font-size: 13px;
            color: #555;
            margin-bottom: 5px;
        }
        .form-group input, .form-group select {
            width: 100%;
            padding: 9px 12px;
            border: 2px solid var(--borda);
            border-radius: 6px;
            font-size: 14px;
        }

        .helper-text {
            font-size: 12px;
            color: var(--texto-suave);
            margin-top: 4px;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #eee;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
            border: none;
            padding: 10px 18px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
        }

        .btn-success {
            background: var(--success);
            color: white;
            border: none;
            padding: 10px 18px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
        }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>📦 Inventário de Rolaria e Subprodutos</h1>
                <p style="margin: 4px 0 0; font-size: 13px; color: var(--texto-suave);">
                    Balanço em tempo real entre entradas/produção, consumos/vendas e acertos de parque
                </p>
            </div>
            <div class="header-actions">
                <button type="button" class="btn-top btn-top-dark" onclick="abrirModalSaldoInicial('rolaria')">
                    🏁 Definir Saldo Inicial
                </button>
                <button type="button" class="btn-top btn-top-primary" onclick="abrirModalAcerto('rolaria')">
                    ⚖️ Registar Acerto Manual
                </button>
            </div>
        </div>

        <?php if (!empty($mensagem)): ?>
            <div class="alert alert-<?php echo $tipoMensagem; ?>">
                <?php echo htmlspecialchars($mensagem); ?>
            </div>
        <?php endif; ?>

        <!-- CARDS DE INVENTÁRIO POR MATERIAL -->
        <div class="inv-grid">
            <?php foreach ($inventario as $key => $item): 
                $classeSaldo = $item['saldo_atual'] >= 0 ? 'saldo-positivo' : 'saldo-negativo';
                $textoCorte = $item['tem_saldo_inicial'] 
                    ? 'Desde ' . date('d/m/Y', strtotime($item['data_corte'])) 
                    : 'Acumulado Total';
            ?>
            <div class="inv-card" style="border-top-color: <?php echo $item['cor']; ?>;">
                <div>
                    <div class="inv-card-header">
                        <span class="inv-card-title"><?php echo $item['icone'] . ' ' . $item['nome']; ?></span>
                        <span class="inv-card-badge"><?php echo $textoCorte; ?></span>
                    </div>

                    <div class="inv-saldo-box">
                        <div class="inv-saldo-label">Stock Atual em Parque / Silo</div>
                        <div class="inv-saldo-valor <?php echo $classeSaldo; ?>">
                            <?php echo number_format($item['saldo_atual'], 3, ',', '.'); ?> m³
                        </div>
                    </div>

                    <div class="inv-detalhes">
                        <div class="inv-linha">
                            <span style="color: var(--texto-suave);">🏁 Saldo Inicial:</span>
                            <strong><?php echo number_format($item['saldo_inicial'], 3, ',', '.'); ?> m³</strong>
                        </div>
                        <div class="inv-linha">
                            <span style="color: var(--success);">➕ <?php echo $item['label_entradas']; ?>:</span>
                            <strong style="color: var(--success);">+<?php echo number_format($item['entradas'], 3, ',', '.'); ?> m³</strong>
                        </div>
                        <div class="inv-linha">
                            <span style="color: var(--danger);">➖ <?php echo $item['label_saidas']; ?>:</span>
                            <strong style="color: var(--danger);">-<?php echo number_format($item['saidas'], 3, ',', '.'); ?> m³</strong>
                        </div>
                        <div class="inv-linha">
                            <span style="color: var(--info);">⚖️ Acertos Manuais:</span>
                            <strong style="color: var(--info);">
                                <?php echo ($item['acertos'] >= 0 ? '+' : '') . number_format($item['acertos'], 3, ',', '.'); ?> m³
                            </strong>
                        </div>
                    </div>
                </div>

                <div class="inv-card-footer">
                    <button type="button" class="btn-card btn-inicial" onclick="abrirModalSaldoInicial('<?php echo $key; ?>')">
                        🏁 Saldo Inicial
                    </button>
                    <button type="button" class="btn-card btn-acerto" onclick="abrirModalAcerto('<?php echo $key; ?>')">
                        ⚖️ Acertar Stock
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- TABELA RESUMO COMPARATIVA -->
        <div class="section">
            <div class="section-title">
                <span>📊 Resumo Consolidado do Inventário</span>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Material</th>
                            <th>Data de Corte</th>
                            <th>Saldo Inicial (m³)</th>
                            <th>Entradas / Produção (m³)</th>
                            <th>Saídas / Consumo (m³)</th>
                            <th>Acertos Manuais (m³)</th>
                            <th>Saldo Atual (m³)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($inventario as $item): ?>
                        <tr>
                            <td><strong><?php echo $item['icone'] . ' ' . $item['nome']; ?></strong></td>
                            <td><?php echo $item['tem_saldo_inicial'] ? date('d/m/Y', strtotime($item['data_corte'])) : '<span style="color:#888;">Início</span>'; ?></td>
                            <td><?php echo number_format($item['saldo_inicial'], 3, ',', '.'); ?></td>
                            <td style="color: var(--success);">+<?php echo number_format($item['entradas'], 3, ',', '.'); ?></td>
                            <td style="color: var(--danger);">-<?php echo number_format($item['saidas'], 3, ',', '.'); ?></td>
                            <td style="color: var(--info);"><?php echo ($item['acertos'] >= 0 ? '+' : '') . number_format($item['acertos'], 3, ',', '.'); ?></td>
                            <td>
                                <strong style="font-size: 15px; color: <?php echo $item['saldo_atual'] >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;">
                                    <?php echo number_format($item['saldo_atual'], 3, ',', '.'); ?> m³
                                </strong>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- HISTÓRICO DE SALDOS INICIAIS E ACERTOS MANUAIS -->
        <div class="section">
            <div class="section-title">
                <span>📋 Histórico de Saldos Iniciais e Acertos Manuais</span>
            </div>

            <?php if (count($historicoAcertos) > 0): ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Material</th>
                            <th>Tipo de Registo</th>
                            <th>Ajuste / Valor (m³)</th>
                            <th>Observação</th>
                            <th>Estado</th>
                            <th>Registado por</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $nomesMat = [
                            'rolaria' => '🪵 Rolaria',
                            'serrim'  => '🪚 Serrim',
                            'estilha' => '🪓 Estilha',
                            'casca'   => '🌲 Casca'
                        ];
                        foreach ($historicoAcertos as $reg): 
                            $isInicial = ($reg['Tipo'] === 'saldo_inicial');
                            $isAtivo   = (intval($reg['Estado']) === 1);
                            $qtd       = floatval($reg['Quantidade']);
                        ?>
                        <tr class="<?php echo $isAtivo ? '' : 'registo-anulado'; ?>">
                            <td><strong><?php echo date('d/m/Y', strtotime($reg['DataRegisto'])); ?></strong></td>
                            <td><?php echo $nomesMat[$reg['Material']] ?? ucfirst($reg['Material']); ?></td>
                            <td class="no-strike">
                                <?php if ($isInicial): ?>
                                    <span class="badge-tipo badge-inicial">🏁 Saldo Inicial</span>
                                <?php else: ?>
                                    <span class="badge-tipo badge-acerto">⚖️ Acerto Manual</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong style="color: <?php echo $isInicial ? 'var(--primary)' : ($qtd >= 0 ? 'var(--success)' : 'var(--danger)'); ?>;">
                                    <?php echo (!$isInicial && $qtd > 0 ? '+' : '') . number_format($qtd, 3, ',', '.'); ?> m³
                                </strong>
                            </td>
                            <td><?php echo htmlspecialchars($reg['Observacao'] ?: '-'); ?></td>
                            <td class="no-strike">
                                <?php if ($isAtivo): ?>
                                    <span class="badge-tipo" style="background:#d4edda; color:#155724;">Ativo</span>
                                <?php else: ?>
                                    <span class="badge-tipo badge-anulado" title="Anulado por <?php echo htmlspecialchars($reg['Canceled_by'] ?? ''); ?> em <?php echo !empty($reg['Canceled_at']) ? date('d/m/Y H:i', strtotime($reg['Canceled_at'])) : ''; ?>">
                                        Anulado
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="no-strike"><?php echo htmlspecialchars($reg['Created_by'] ?: '-'); ?></td>
                            <td class="no-strike">
                                <?php if ($isAtivo): ?>
                                <form method="post" action="inventario.php" style="display:inline;" onsubmit="return confirm('Tem a certeza que deseja anular este registo? O saldo será recalculado automaticamente.');">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="anular_acerto">
                                    <input type="hidden" name="acerto_id" value="<?php echo intval($reg['AcertoID']); ?>">
                                    <button type="submit" class="btn-danger-sm">🚫 Anular</button>
                                </form>
                                <?php else: ?>
                                    <span style="font-size:12px; color:#888;">
                                        Por <?php echo htmlspecialchars($reg['Canceled_by'] ?: '-'); ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <p style="text-align: center; color: var(--texto-suave); padding: 20px 0; font-style: italic;">
                    Ainda não existem saldos iniciais ou acertos manuais registados.
                </p>
            <?php endif; ?>
        </div>
    </div>

    <!-- MODAL 1: DEFINIR SALDO INICIAL -->
    <div class="modal-overlay" id="modalSaldoInicial" onclick="fecharModalSeFundo(event, 'modalSaldoInicial')">
        <div class="modal-box">
            <div class="modal-header">
                <h3>🏁 Definir Saldo Inicial de Inventário</h3>
                <button type="button" class="modal-close" onclick="fecharModal('modalSaldoInicial')">&times;</button>
            </div>
            <form method="post" action="inventario.php">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="definir_saldo_inicial">

                <div class="form-group">
                    <label for="init_material">Material</label>
                    <select id="init_material" name="material" required>
                        <option value="rolaria">🪵 Rolaria</option>
                        <option value="serrim">🪚 Serrim</option>
                        <option value="estilha">🪓 Estilha</option>
                        <option value="casca">🌲 Casca</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="init_data">Data de Início da Contagem</label>
                    <input type="date" id="init_data" name="data_registo" value="<?php echo date('Y-m-d'); ?>" required>
                    <div class="helper-text">Apenas entradas, produções e saídas a partir desta data serão somadas ao saldo inicial.</div>
                </div>

                <div class="form-group">
                    <label for="init_quantidade">Saldo Inicial em Parque / Silo (m³)</label>
                    <input type="number" id="init_quantidade" name="quantidade" min="0" step="0.001" placeholder="Ex: 450.000" required>
                </div>

                <div class="form-group">
                    <label for="init_observacao">Observação</label>
                    <input type="text" id="init_observacao" name="observacao" placeholder="Ex: Inventário físico inicial de arranque">
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="fecharModal('modalSaldoInicial')">Cancelar</button>
                    <button type="submit" class="btn-success">💾 Guardar Saldo Inicial</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 2: REGISTAR ACERTO MANUAL -->
    <div class="modal-overlay" id="modalAcertoManual" onclick="fecharModalSeFundo(event, 'modalAcertoManual')">
        <div class="modal-box">
            <div class="modal-header">
                <h3>⚖️ Acertar Valor do Inventário</h3>
                <button type="button" class="modal-close" onclick="fecharModal('modalAcertoManual')">&times;</button>
            </div>
            <form method="post" action="inventario.php">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="acerto_manual">

                <div class="form-group">
                    <label for="acerto_material">Material</label>
                    <select id="acerto_material" name="material" onchange="atualizarInfoSaldoAtual()" required>
                        <option value="rolaria">🪵 Rolaria</option>
                        <option value="serrim">🪚 Serrim</option>
                        <option value="estilha">🪓 Estilha</option>
                        <option value="casca">🌲 Casca</option>
                    </select>
                    <div class="helper-text" id="infoSaldoAtualTexto"></div>
                </div>

                <div class="form-group">
                    <label for="modo_acerto">Método de Acerto</label>
                    <select id="modo_acerto" name="modo_acerto" onchange="alternarModoAcerto()">
                        <option value="contagem_real">📏 Contagem Física Real (Definir o novo stock exato)</option>
                        <option value="diferenca">➕/➖ Ajuste por Diferença (Somar ou subtrair m³)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="acerto_data">Data do Acerto</label>
                    <input type="date" id="acerto_data" name="data_registo" value="<?php echo date('Y-m-d'); ?>" required>
                </div>

                <div class="form-group">
                    <label for="acerto_quantidade" id="label_acerto_quantidade">Stock Real Contado (m³)</label>
                    <input type="number" id="acerto_quantidade" name="quantidade" step="0.001" placeholder="Ex: 320.500" required>
                    <div class="helper-text" id="helper_acerto_quantidade">O sistema calculará automaticamente a diferença (+/-) face ao saldo atual.</div>
                </div>

                <div class="form-group">
                    <label for="acerto_observacao">Motivo / Observação</label>
                    <input type="text" id="acerto_observacao" name="observacao" placeholder="Ex: Medição física mensal / Quebra de humidade" required>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="fecharModal('modalAcertoManual')">Cancelar</button>
                    <button type="submit" class="btn-success">💾 Aplicar Acerto</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    const saldosAtuais = {
        rolaria: <?php echo json_encode(round($inventario['rolaria']['saldo_atual'], 3)); ?>,
        serrim:  <?php echo json_encode(round($inventario['serrim']['saldo_atual'], 3)); ?>,
        estilha: <?php echo json_encode(round($inventario['estilha']['saldo_atual'], 3)); ?>,
        casca:   <?php echo json_encode(round($inventario['casca']['saldo_atual'], 3)); ?>
    };

    function abrirModalSaldoInicial(material) {
        document.getElementById('init_material').value = material;
        document.getElementById('modalSaldoInicial').classList.add('active');
    }

    function abrirModalAcerto(material) {
        document.getElementById('acerto_material').value = material;
        document.getElementById('modo_acerto').value = 'contagem_real';
        alternarModoAcerto();
        atualizarInfoSaldoAtual();
        document.getElementById('modalAcertoManual').classList.add('active');
    }

    function atualizarInfoSaldoAtual() {
        const mat = document.getElementById('acerto_material').value;
        const saldo = saldosAtuais[mat] ?? 0;
        document.getElementById('infoSaldoAtualTexto').innerHTML =
            'Saldo atual no sistema: <strong>' + saldo.toLocaleString('pt-PT', { minimumFractionDigits: 3, maximumFractionDigits: 3 }) + ' m³</strong>';
    }

    function alternarModoAcerto() {
        const modo = document.getElementById('modo_acerto').value;
        const label = document.getElementById('label_acerto_quantidade');
        const helper = document.getElementById('helper_acerto_quantidade');
        const input = document.getElementById('acerto_quantidade');

        if (modo === 'contagem_real') {
            label.textContent = 'Stock Real Contado no Parque / Silo (m³)';
            helper.textContent = 'O sistema calcula automaticamente a diferença (+/-) para que o saldo passe a ser exatamente este valor.';
            input.min = '0';
            input.placeholder = 'Ex: 320.500';
        } else {
            label.textContent = 'Diferença a Adicionar ou Subtrair (m³)';
            helper.textContent = 'Use valores positivos (ex: 15.5) para aumentar o stock ou negativos (ex: -12.3) para reduzir.';
            input.removeAttribute('min');
            input.placeholder = 'Ex: -12.500 ou 15.000';
        }
    }

    function fecharModal(id) {
        document.getElementById(id).classList.remove('active');
    }

    function fecharModalSeFundo(event, id) {
        if (event.target.id === id) {
            fecharModal(id);
        }
    }

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            fecharModal('modalSaldoInicial');
            fecharModal('modalAcertoManual');
        }
    });
    </script>
</body>
</html>
<?php $link->close(); ?>