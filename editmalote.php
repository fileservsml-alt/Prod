<?php
require_once __DIR__ . '/config.php';
require_once "config.php";
checkAuth();

// Ativar debug de erros
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Configuração de paginação
$registros_por_pagina = isset($_GET['por_pagina']) 
    ? intval($_GET['por_pagina']) 
    : 20;

// Função para obter a designação do lote no formato "Lote/Estufa"
function getLoteNome($link, $loteID) {
    if (empty($loteID) || !is_numeric($loteID)) return '';
    
    $sql = "SELECT Lote, Estufa FROM tbllotes WHERE LoteID = ?";
    $stmt = $link->prepare($sql);
    if (!$stmt) return '';
    
    $stmt->bind_param("i", $loteID);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    
    if ($row) {
        $loteNome = htmlspecialchars($row['Lote'], ENT_QUOTES, 'UTF-8');
        $estufaNome = htmlspecialchars($row['Estufa'], ENT_QUOTES, 'UTF-8');
        return $loteNome . '/' . $estufaNome;
    }
    
    return '';
}

// Função para validar dimensões
function validarDimensao($valor, $nome, $min = 1, $max = 5000) {
    $valor = intval($valor);
    if ($valor < $min || $valor > $max) {
        throw new Exception("$nome deve estar entre $min e $max mm");
    }
    return $valor;
}

// Função para obter dados da carga
function getCargaData($link, $cargaid) {
    if (empty($cargaid) || !is_numeric($cargaid)) return '';
    
    $sql = "SELECT Carga FROM tblcargas WHERE CargasID = ?";
    $stmt = $link->prepare($sql);
    if (!$stmt) return '';
    
    $stmt->bind_param("i", $cargaid);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    
    return $row ? htmlspecialchars($row['Carga'], ENT_QUOTES, 'UTF-8') : '';
}

// Função para obter o nome do estado
function getEstadoNome($link, $estadoID) {
    if ($estadoID === null || $estadoID === '') return 'Desconhecido';
    
    $sql = "SELECT Estado FROM tblestado WHERE EstadoID = ?";
    $stmt = $link->prepare($sql);
    if (!$stmt) return 'Desconhecido';
    
    $stmt->bind_param("i", $estadoID);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    
    return $row ? $row['Estado'] : 'Desconhecido';
}

// Função para obter a cor do badge baseado no estado
function getEstadoBadgeClass($estadoID) {
    switch ($estadoID) {
        case 0: return 'badge-anulado';
        case 1: return 'badge-espera';
        case 2: return 'badge-producao';
        case 3: return 'badge-produzido';
        case 4: return 'badge-tratamento';
        case 5: return 'badge-arrefecimento';
        case 6: return 'badge-fkr';
        case 7: return 'badge-pronto';
        case 8: return 'badge-carregado';
        case 9: return 'badge-faturado';
        case 10: return 'badge-pago';
        default: return 'badge-ativo';
    }
}

// Fábricas (sites) e linhas para o formulário de criação
$fabricas = [];
$resFab = $link->query("SELECT siteID, site FROM tblsites ORDER BY site");
if ($resFab) {
    while ($f = $resFab->fetch_assoc()) {
        $fabricas[] = $f;
    }
}

$linhas = [];
$resLinhas = $link->query("SELECT linhaID, linha, fabrica FROM tbllinha ORDER BY linha");
if ($resLinhas) {
    while ($l = $resLinhas->fetch_assoc()) {
        $linhas[] = $l;
    }
}

function buscarMalotes($link, $filtros, $pagina = 1, $por_pagina = 50) {
    $offset = ($pagina - 1) * $por_pagina;
    
    $conditions = [];
    $params = [];
    $types = '';
    
    // Filtros básicos
    if (!empty($filtros['passaporte'])) {
        $conditions[] = "Passaporte LIKE CONCAT('%', ?, '%')";
        $params[] = $filtros['passaporte'];
        $types .= 's';
    }
    if (!empty($filtros['comprimento']) && is_numeric($filtros['comprimento'])) {
        $conditions[] = "Part_length = ?";
        $params[] = $filtros['comprimento'];
        $types .= 'i';
    }
    if (!empty($filtros['largura']) && is_numeric($filtros['largura'])) {
        $conditions[] = "Part_width = ?";
        $params[] = $filtros['largura'];
        $types .= 'i';
    }
    if (!empty($filtros['espessura']) && is_numeric($filtros['espessura'])) {
        $conditions[] = "Part_thick = ?";
        $params[] = $filtros['espessura'];
        $types .= 'i';
    }
    
    if (!empty($filtros['lote'])) {

        $conditions[] = "Lote IN (
            SELECT LoteID
            FROM tbllotes
            WHERE Lote LIKE CONCAT('%', ?, '%')
            OR CONCAT(Lote,'/',Estufa) LIKE CONCAT('%', ?, '%')
        )";

        $params[] = $filtros['lote'];
        $params[] = $filtros['lote'];
        $types .= "ss";
    }

    if (!empty($filtros['carga'])) {

        $conditions[] = "Carga IN (
            SELECT CargasID
            FROM tblcargas
            WHERE Carga LIKE CONCAT('%', ?, '%')
        )";

        $params[] = $filtros['carga'];
        $types .= "s";
    }

    if (!empty($filtros['data_inicio'])) {
        $data_inicio = date('Y-m-d', strtotime($filtros['data_inicio']));
        if ($data_inicio) {
            $conditions[] = "created_at >= ?";
            $params[] = $data_inicio;
            $types .= 's';
        }
    }
    if (!empty($filtros['data_fim'])) {
        $data_fim = date('Y-m-d', strtotime($filtros['data_fim']));
        if ($data_fim) {
            $conditions[] = "created_at <= DATE_ADD(?, INTERVAL 1 DAY)";
            $params[] = $data_fim;
            $types .= 's';
        }
    }
    
    // Filtro de estado
    $incluir_anulados = isset($filtros['incluir_anulados']) && $filtros['incluir_anulados'] == '1';
    $incluir_carregados = isset($filtros['incluir_carregados']) && $filtros['incluir_carregados'] == '1';
    
    if (!$incluir_anulados && !$incluir_carregados) {
        $conditions[] = "(Estado IS NULL OR Estado NOT IN (0, 8, 9, 10))";
    } elseif ($incluir_anulados && !$incluir_carregados) {
        $conditions[] = "(Estado IS NULL OR Estado NOT IN (8, 9, 10))";
    } elseif (!$incluir_anulados && $incluir_carregados) {
        $conditions[] = "(Estado IS NULL OR Estado != 0)";
    }
    
    // Total de registros
    $count_sql = "SELECT COUNT(*) as total FROM tblmalotes";
    if (!empty($conditions)) {
        $count_sql .= " WHERE " . implode(" AND ", $conditions);
    }
    
    $count_stmt = $link->prepare($count_sql);
    if (!empty($params)) {
        $count_stmt->bind_param($types, ...$params);
    }
    $count_stmt->execute();
    $total_registros = $count_stmt->get_result()->fetch_assoc()['total'];
    $count_stmt->close();
    
    // Query principal
    $sql = "SELECT * FROM tblmalotes";
    if (!empty($conditions)) {
        $sql .= " WHERE " . implode(" AND ", $conditions);
    }
    $sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
    
    $params[] = $por_pagina;
    $params[] = $offset;
    $types .= 'ii';
    
    $stmt = $link->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    
    return [
        'dados' => $stmt->get_result(),
        'total' => $total_registros,
        'pagina_atual' => $pagina,
        'total_paginas' => ceil($total_registros / $por_pagina),
        'por_pagina' => $por_pagina
    ];
}

// Função para atualizar os campos calculados de um malote
function atualizarCamposCalculados($link, $maloteID) {
    $stmt = $link->prepare("SELECT Part_qual, Part_length, Part_width, Part_thick, Part_num, Trav_qual, Trav_length, Trav_width, Trav_thick, Trav_num FROM tblmalotes WHERE MaloteID = ?");
    $stmt->bind_param("i", $maloteID);
    $stmt->execute();
    $dados = $stmt->get_result()->fetch_assoc();
    
    if ($dados) {
        $part_qual = (int)($dados['Part_qual'] ?? 0);
        $part_num = (int)($dados['Part_num'] ?? 1);
        $part_length = (int)($dados['Part_length'] ?? 0);
        $part_width = (int)($dados['Part_width'] ?? 0);
        $part_thick = (int)($dados['Part_thick'] ?? 0);
        
        $trav_qual = $dados['Trav_qual'] !== null ? (int)$dados['Trav_qual'] : null;
        $trav_num = $dados['Trav_num'] !== null ? (int)$dados['Trav_num'] : null;
        $trav_length = $dados['Trav_length'] ?? null;
        $trav_width = $dados['Trav_width'] ?? null;
        $trav_thick = $dados['Trav_thick'] ?? null;
        
        // Se não houver travamentos (trav_num = 0 ou null), zerar tudo
        if (empty($trav_num) || $trav_num == 0) {
            $trav_qual = null;
            $trav_num = null;
            $trav_length = null;
            $trav_width = null;
            $trav_thick = null;
        }
        
        // Constrói strings de tamanho
        if ($part_qual == 1){
            $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick}";
            $mal_partsize = "{$part_length}X{$part_width}X{$part_thick}";
        } else {
            $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
            $mal_partsize = "{$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
        }
        
        if ($trav_num > 0 && !empty($trav_qual)) {
            if ($trav_qual == 1){
                $travsize = "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick}";
                $mal_travsize = "{$trav_length}X{$trav_width}X{$trav_thick}";
            } else {
                $travsize = "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª";
                $mal_travsize = "{$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª";
            }
        } else {
            $travsize = "";
            $mal_travsize = "";
        }
        
        $medida_part = "{$part_length}X{$part_width}X{$part_thick}";
        $medida_trav = ($trav_num > 0) ? "{$trav_length}X{$trav_width}X{$trav_thick}" : "";
        
        // Atualizar todos os campos calculados
        $update = $link->prepare("UPDATE tblmalotes SET 
            Partsize = ?, 
            Travsize = ?, 
            Mal_partsize = ?,
            Mal_travsize = ?,
            medida_part = ?, 
            medida_trav = ? 
            WHERE MaloteID = ?");
        
        $update->bind_param("ssssssi", 
            $partsize, 
            $travsize, 
            $mal_partsize,
            $mal_travsize,
            $medida_part, 
            $medida_trav, 
            $maloteID
        );
        $update->execute();
        $update->close();
    }
    $stmt->close();
}

// Função para criar múltiplos malotes
function criarMultiplosMalotes($link, $dados, $quantidade) {
    $ids_criados = [];
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
    $estado = 3;
    $fabrica = (int)($dados['Fabrica'] ?? 0);
    $linha = (int)($dados['Linha'] ?? 0);
    
    for ($i = 0; $i < $quantidade; $i++) {
        $part_qual = (int)($dados['Part_qual'] ?? 0);
        $part_num = (int)($dados['Part_num'] ?? 1);
        $part_length = (int)($dados['Part_length'] ?? 0);
        $part_width = (int)($dados['Part_width'] ?? 0);
        $part_thick = (int)($dados['Part_thick'] ?? 0);
        
        $trav_qual = isset($dados['Trav_qual']) && $dados['Trav_qual'] !== '' ? (int)$dados['Trav_qual'] : null;
        $trav_num = isset($dados['Trav_num']) && $dados['Trav_num'] !== '' ? (int)$dados['Trav_num'] : null;
        $trav_length = $dados['Trav_length'] ?? null;
        $trav_width = $dados['Trav_width'] ?? null;
        $trav_thick = $dados['Trav_thick'] ?? null;
        
        // Se não houver travamentos (trav_num = 0 ou null), zerar tudo
        if (empty($trav_num) || $trav_num == 0) {
            $trav_qual = $trav_num = $trav_length = $trav_width = $trav_thick = null;
        }
        
        // Constrói strings de tamanho (mesma lógica do create)
        if ($part_qual == 1){
            $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick}";
            $mal_partsize = "{$part_length}X{$part_width}X{$part_thick}";
        } else {
            $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
            $mal_partsize = "{$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
        }
        
        if ($trav_num > 0 && !empty($trav_qual)) {
            if ($trav_qual == 1){
                $travsize = "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick}";
                $mal_travsize = "{$trav_length}X{$trav_width}X{$trav_thick}";
            } else {
                $travsize = "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª";
                $mal_travsize = "{$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª";
            }
        } else {
            $travsize = "";
            $mal_travsize = "";
        }
        
        $medida_part = "{$part_length}X{$part_width}X{$part_thick}";
        $medida_trav = ($trav_num > 0) ? "{$trav_length}X{$trav_width}X{$trav_thick}" : "";
        
        $sql = "INSERT INTO tblmalotes (
            Part_qual, Part_num, Part_length, Part_width, Part_thick,
            Trav_qual, Trav_num, Trav_length, Trav_width, Trav_thick,
            Estado, site, linha, Partsize, Travsize, Mal_partsize, Mal_travsize, 
            medida_part, medida_trav, created_by, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = mysqli_prepare($link, $sql);
        
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'iiiiiiiiiiiiissssssss', 
                $part_qual, $part_num, $part_length, $part_width, $part_thick,
                $trav_qual, $trav_num, $trav_length, $trav_width, $trav_thick,
                $estado, $fabrica, $linha, $partsize, $travsize, $mal_partsize, $mal_travsize,
                $medida_part, $medida_trav, $username, $currentTime
            );
            
            if (mysqli_stmt_execute($stmt)) {
                $ids_criados[] = mysqli_insert_id($link);
            }
            mysqli_stmt_close($stmt);
        }
    }
    
    return $ids_criados;
}

// Função para buscar múltiplos malotes para edição em bloco
function buscarMalotesParaEdicaoBloco($link, $ids) {
    if (empty($ids)) return [];
    
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));
    
    $stmt = $link->prepare("SELECT * FROM tblmalotes WHERE MaloteID IN ($placeholders)");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $malotes = [];
    while ($row = $result->fetch_assoc()) {
        $malotes[] = $row;
    }
    
    return $malotes;
}

// Função para analisar quais campos são comuns entre os malotes
function analisarCamposComuns($malotes) {
    if (empty($malotes)) return [];
    
    $campos = [
        'Estado' => 'Estado',
        'Part_qual' => 'Qualidade Madeira',
        'Part_num' => 'Nº Peças Madeira',
        'Part_length' => 'Comprimento Madeira',
        'Part_width' => 'Largura Madeira',
        'Part_thick' => 'Espessura Madeira',
        'Trav_qual' => 'Qualidade Travamentos',
        'Trav_num' => 'Nº Peças Travamentos',
        'Trav_length' => 'Comprimento Travamentos',
        'Trav_width' => 'Largura Travamentos',
        'Trav_thick' => 'Espessura Travamentos',
        'Obs' => 'Observações'
    ];
    
    $estadosMap = [1=>'Em Espera',2=>'Em Produção',3=>'Produzido',4=>'Tratamento HT',5=>'Arrefecimento',6=>'Tratamento FKR',7=>'Pronto a Carregar',0=>'Anulado',8=>'Carregado',9=>'Faturado',10=>'Pago'];
    
    $resultado = [];
    foreach ($campos as $campo => $label) {
        $valores = array_values(array_unique(array_column($malotes, $campo)));
        
        if ($campo === 'Estado') {
            $valoresTexto = array_map(function($v) use ($estadosMap) {
                return $estadosMap[$v] ?? $v;
            }, $valores);
        } else {
            $valoresTexto = $valores;
        }
        
        if (count($valores) === 1) {
            $resultado[$campo] = [
                'comum' => true, 
                'valor' => $valores[0],
                'valor_texto' => $valoresTexto[0],
                'label' => $label
            ];
        } else {
            $valoresLimpos = array_filter($valores, function($v) {
                return $v !== null && $v !== '';
            });
            
            if (count($valoresLimpos) <= 1 && count($valores) > 1) {
                $valorComum = !empty($valoresLimpos) ? reset($valoresLimpos) : null;
                $resultado[$campo] = [
                    'comum' => true,
                    'valor' => $valorComum,
                    'valor_texto' => $campo === 'Estado' ? ($estadosMap[$valorComum] ?? $valorComum) : $valorComum,
                    'label' => $label,
                    'aviso' => 'Alguns registos têm este campo vazio'
                ];
            } else {
                $resultado[$campo] = [
                    'comum' => false, 
                    'valores' => $valores,
                    'valores_texto' => $valoresTexto,
                    'label' => $label
                ];
            }
        }
    }
    
    return $resultado;
}

// Função para atualizar múltiplos malotes com validação inteligente
function atualizarMultiplosMalotes($link, $ids, $dadosAlterados) {
    if (empty($ids)) return 0;
    
    $atualizados = 0;
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));
    
    // Buscar todos os malotes de uma vez
    $stmt = $link->prepare("SELECT * FROM tblmalotes WHERE MaloteID IN ($placeholders)");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $malotes = [];
    while ($row = $result->fetch_assoc()) {
        $malotes[$row['MaloteID']] = $row;
    }
    $stmt->close();
    
    foreach ($malotes as $id => $malote) {
        // Verificar se pode ser editado
        if (in_array($malote['Estado'], [8, 9, 10])) {
            continue;
        }
        
        $alteracoes = [];
        $params = [];
        $tipos = '';
        $houveAlteracao = false;
        $precisaRecalcular = false; // Adicionar esta variável
        
        // Estado
        if (isset($dadosAlterados['Estado']) && $dadosAlterados['Estado'] !== '') {
            $novoEstado = intval($dadosAlterados['Estado']);
            if ($malote['Estado'] != $novoEstado) {
                $alteracoes[] = "Estado = ?";
                $params[] = $novoEstado;
                $tipos .= 'i';
                $houveAlteracao = true;
            }
        }
        
        // Observações
        if (isset($dadosAlterados['Obs']) && $dadosAlterados['Obs'] !== '') {
            if ($malote['Obs'] != $dadosAlterados['Obs']) {
                $alteracoes[] = "Obs = ?";
                $params[] = $dadosAlterados['Obs'];
                $tipos .= 's';
                $houveAlteracao = true;
            }
        }
        
        // Madeira - Qualidade
        if (isset($dadosAlterados['Part_qual']) && $dadosAlterados['Part_qual'] !== '') {
            $novoValor = intval($dadosAlterados['Part_qual']);
            if ($malote['Part_qual'] != $novoValor) {
                $alteracoes[] = "Part_qual = ?";
                $params[] = $novoValor;
                $tipos .= 'i';
                $houveAlteracao = true;
                $precisaRecalcular = true; // Marcar para recalcular
            }
        }
        
        // Madeira - Nº Peças
        if (isset($dadosAlterados['Part_num']) && $dadosAlterados['Part_num'] !== '') {
            $novoValor = intval($dadosAlterados['Part_num']);
            if ($malote['Part_num'] != $novoValor) {
                $alteracoes[] = "Part_num = ?";
                $params[] = $novoValor;
                $tipos .= 'i';
                $houveAlteracao = true;
                $precisaRecalcular = true;
            }
        }
        
        // Madeira - Comprimento
        if (isset($dadosAlterados['Part_length']) && $dadosAlterados['Part_length'] !== '') {
            $novoValor = intval($dadosAlterados['Part_length']);
            if ($malote['Part_length'] != $novoValor) {
                $alteracoes[] = "Part_length = ?";
                $params[] = $novoValor;
                $tipos .= 'i';
                $houveAlteracao = true;
                $precisaRecalcular = true;
            }
        }
        
        // Madeira - Largura
        if (isset($dadosAlterados['Part_width']) && $dadosAlterados['Part_width'] !== '') {
            $novoValor = intval($dadosAlterados['Part_width']);
            if ($malote['Part_width'] != $novoValor) {
                $alteracoes[] = "Part_width = ?";
                $params[] = $novoValor;
                $tipos .= 'i';
                $houveAlteracao = true;
                $precisaRecalcular = true;
            }
        }
        
        // Madeira - Espessura
        if (isset($dadosAlterados['Part_thick']) && $dadosAlterados['Part_thick'] !== '') {
            $novoValor = intval($dadosAlterados['Part_thick']);
            if ($malote['Part_thick'] != $novoValor) {
                $alteracoes[] = "Part_thick = ?";
                $params[] = $novoValor;
                $tipos .= 'i';
                $houveAlteracao = true;
                $precisaRecalcular = true;
            }
        }
        
        // Travamentos - Qualidade
        if (isset($dadosAlterados['Trav_qual']) && $dadosAlterados['Trav_qual'] !== '') {
            $novoValor = intval($dadosAlterados['Trav_qual']);
            if ($malote['Trav_qual'] != $novoValor) {
                $alteracoes[] = "Trav_qual = ?";
                $params[] = $novoValor;
                $tipos .= 'i';
                $houveAlteracao = true;
                $precisaRecalcular = true;
            }
        }
        
        // Travamentos - Nº Peças
        if (isset($dadosAlterados['Trav_num']) && $dadosAlterados['Trav_num'] !== '') {
            $novoValor = intval($dadosAlterados['Trav_num']);
            if ($malote['Trav_num'] != $novoValor) {
                $alteracoes[] = "Trav_num = ?";
                $params[] = $novoValor;
                $tipos .= 'i';
                $houveAlteracao = true;
                $precisaRecalcular = true;
            }
        }
        
        // Travamentos - Comprimento
        if (isset($dadosAlterados['Trav_length']) && $dadosAlterados['Trav_length'] !== '') {
            $novoValor = intval($dadosAlterados['Trav_length']);
            if ($malote['Trav_length'] != $novoValor) {
                $alteracoes[] = "Trav_length = ?";
                $params[] = $novoValor;
                $tipos .= 'i';
                $houveAlteracao = true;
                $precisaRecalcular = true;
            }
        }
        
        // Travamentos - Largura
        if (isset($dadosAlterados['Trav_width']) && $dadosAlterados['Trav_width'] !== '') {
            $novoValor = intval($dadosAlterados['Trav_width']);
            if ($malote['Trav_width'] != $novoValor) {
                $alteracoes[] = "Trav_width = ?";
                $params[] = $novoValor;
                $tipos .= 'i';
                $houveAlteracao = true;
                $precisaRecalcular = true;
            }
        }
        
        // Travamentos - Espessura
        if (isset($dadosAlterados['Trav_thick']) && $dadosAlterados['Trav_thick'] !== '') {
            $novoValor = intval($dadosAlterados['Trav_thick']);
            if ($malote['Trav_thick'] != $novoValor) {
                $alteracoes[] = "Trav_thick = ?";
                $params[] = $novoValor;
                $tipos .= 'i';
                $houveAlteracao = true;
                $precisaRecalcular = true;
            }
        }
        
        // Se não houve alteração, pula este malote
        if (!$houveAlteracao) {
            continue;
        }
        
        // Adicionar campos de auditoria
        $alteracoes[] = "edited_by = ?";
        $alteracoes[] = "edited_at = NOW()";
        $params[] = $_SESSION['username'];
        $tipos .= 's';
        $params[] = $id;
        $tipos .= 'i';
        
        // Executar UPDATE
        $sql = "UPDATE tblmalotes SET " . implode(", ", $alteracoes) . " WHERE MaloteID = ?";
        $updateStmt = $link->prepare($sql);
        
        if ($updateStmt) {
            $updateStmt->bind_param($tipos, ...$params);
            if ($updateStmt->execute()) {
                // SEMPRE recalcular se houve alteração nas dimensões
                if ($precisaRecalcular) {
                    atualizarCamposCalculados($link, $id);
                }
                $atualizados++;
            }
            $updateStmt->close();
        }
    }
    
    return $atualizados;
}

// Processar requisições AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    header('Content-Type: application/json');
    
    // Buscar malote para edição individual
    if (isset($_POST['action']) && $_POST['action'] === 'get_malote') {
        try {
            $id = $_POST['id'];
            $stmt = $link->prepare("SELECT * FROM tblmalotes WHERE MaloteID = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            $malote = $result->fetch_assoc();
            
            if ($malote) {
                if (!empty($malote['Carga'])) {
                    $carga_stmt = $link->prepare("SELECT Carga FROM tblcargas WHERE CargasID = ?");
                    $carga_stmt->bind_param("i", $malote['Carga']);
                    $carga_stmt->execute();
                    $carga_result = $carga_stmt->get_result();
                    $carga = $carga_result->fetch_assoc();
                    $malote['CargaNome'] = $carga ? $carga['Carga'] : '';
                    $carga_stmt->close();
                }
                echo json_encode(['success' => true, 'dados' => $malote, 'tipo' => 'individual']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Malote não encontrado']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // Buscar malotes para edição em bloco
    if (isset($_POST['action']) && $_POST['action'] === 'get_malotes_bloco') {
        try {
            $ids = $_POST['ids'] ?? [];
            if (empty($ids)) {
                throw new Exception('Nenhum malote selecionado');
            }
            
            $malotes = buscarMalotesParaEdicaoBloco($link, $ids);
            $camposComuns = analisarCamposComuns($malotes);
            
            echo json_encode([
                'success' => true, 
                'dados' => $malotes,
                'campos_comuns' => $camposComuns,
                'quantidade' => count($malotes),
                'tipo' => 'bloco'
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // Atualizar malote individual
    if (isset($_POST['action']) && $_POST['action'] === 'update') {
        try {
            $id = $_POST['id'];
            
            // Validar dimensões
            validarDimensao($_POST['Part_length'], 'Comprimento', 1, 3000);
            validarDimensao($_POST['Part_width'], 'Largura', 1, 1500);
            validarDimensao($_POST['Part_thick'], 'Espessura', 1, 500);
            
            $checkStmt = $link->prepare("SELECT Estado FROM tblmalotes WHERE MaloteID = ?");
            $checkStmt->bind_param("i", $id);
            $checkStmt->execute();
            $result = $checkStmt->get_result();
            $estadoAtual = $result->fetch_assoc()['Estado'];
            $checkStmt->close();
            
            if (in_array($estadoAtual, [8, 9, 10])) {
                echo json_encode(['success' => false, 'message' => 'Malote carregado/faturado/pago não pode ser editado!']);
                exit;
            }
            
            $stmt = $link->prepare("UPDATE tblmalotes SET 
                Estado = ?,
                Part_qual = ?,
                Part_num = ?,
                Part_length = ?,
                Part_width = ?,
                Part_thick = ?,
                Trav_qual = ?,
                Trav_num = ?,
                Trav_length = ?,
                Trav_width = ?,
                Trav_thick = ?,
                Obs = ?,
                edited_by = ?,
                edited_at = NOW()
                WHERE MaloteID = ?");
            
            if (!$stmt) {
                throw new Exception('Erro na preparação da query: ' . $link->error);
            }
            
            $stmt->bind_param("iiiiiiiiiiissi", 
                $_POST['Estado'],
                $_POST['Part_qual'],
                $_POST['Part_num'],
                $_POST['Part_length'],
                $_POST['Part_width'],
                $_POST['Part_thick'],
                $_POST['Trav_qual'],
                $_POST['Trav_num'],
                $_POST['Trav_length'],
                $_POST['Trav_width'],
                $_POST['Trav_thick'],
                $_POST['Obs'],
                $_SESSION['username'],
                $id
            );
            
            if ($stmt->execute()) {
                // Calcular os campos diretamente aqui (solução que funcionou)
                $part_qual = intval($_POST['Part_qual']);
                $part_num = intval($_POST['Part_num']);
                $part_length = intval($_POST['Part_length']);
                $part_width = intval($_POST['Part_width']);
                $part_thick = intval($_POST['Part_thick']);
                
                $trav_qual = !empty($_POST['Trav_qual']) ? intval($_POST['Trav_qual']) : null;
                $trav_num = !empty($_POST['Trav_num']) ? intval($_POST['Trav_num']) : null;
                $trav_length = !empty($_POST['Trav_length']) ? intval($_POST['Trav_length']) : null;
                $trav_width = !empty($_POST['Trav_width']) ? intval($_POST['Trav_width']) : null;
                $trav_thick = !empty($_POST['Trav_thick']) ? intval($_POST['Trav_thick']) : null;
                
                // Se não houver travamentos, limpar os campos
                if (empty($trav_num) || $trav_num == 0) {
                    $trav_qual = null;
                    $trav_num = null;
                    $trav_length = null;
                    $trav_width = null;
                    $trav_thick = null;
                }
                
                // Gerar strings para madeira
                if ($part_qual == 1) {
                    $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick}";
                    $mal_partsize = "{$part_length}X{$part_width}X{$part_thick}";
                } else {
                    $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
                    $mal_partsize = "{$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
                }
                
                // Gerar strings para travamentos
                if ($trav_num > 0 && !empty($trav_qual)) {
                    if ($trav_qual == 1) {
                        $travsize = "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick}";
                        $mal_travsize = "{$trav_length}X{$trav_width}X{$trav_thick}";
                    } else {
                        $travsize = "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª";
                        $mal_travsize = "{$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª";
                    }
                } else {
                    $travsize = "";
                    $mal_travsize = "";
                }
                
                $medida_part = "{$part_length}X{$part_width}X{$part_thick}";
                $medida_trav = ($trav_num > 0 && !empty($trav_length) && !empty($trav_width) && !empty($trav_thick)) 
                    ? "{$trav_length}X{$trav_width}X{$trav_thick}" 
                    : "";
                
                // Atualizar campos calculados
                $updateCalc = $link->prepare("UPDATE tblmalotes SET 
                    Partsize = ?, 
                    Travsize = ?, 
                    Mal_partsize = ?, 
                    Mal_travsize = ?, 
                    medida_part = ?, 
                    medida_trav = ? 
                    WHERE MaloteID = ?");
                
                $updateCalc->bind_param("ssssssi", 
                    $partsize, 
                    $travsize, 
                    $mal_partsize, 
                    $mal_travsize, 
                    $medida_part, 
                    $medida_trav, 
                    $id
                );
                $updateCalc->execute();
                $updateCalc->close();
                
                echo json_encode(['success' => true, 'message' => 'Malote atualizado com sucesso!']);
            } else {
                throw new Exception($stmt->error);
            }
            $stmt->close();
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // Atualizar múltiplos malotes (edição em bloco)
    if (isset($_POST['action']) && $_POST['action'] === 'update_bloco') {
        try {
            $ids = json_decode($_POST['ids'], true);
            $dados = json_decode($_POST['dados'], true);
            
            if (empty($ids)) {
                throw new Exception('Nenhum malote selecionado');
            }
            
            if (empty($dados)) {
                throw new Exception('Nenhum dado para atualizar');
            }
            
            $atualizados = atualizarMultiplosMalotes($link, $ids, $dados);
            
            echo json_encode(['success' => true, 'message' => $atualizados . ' malote(s) atualizado(s) com sucesso!']);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // Criar novo(s) malote(s)
    if (isset($_POST['action']) && $_POST['action'] === 'create') {
        try {
            $quantidade = intval($_POST['PartsQty']);
            if ($quantidade < 1) {
                throw new Exception('Quantidade de malotes deve ser pelo menos 1');
            }
            
            // Validar dimensões
            validarDimensao($_POST['Part_length'], 'Comprimento', 1, 3000);
            validarDimensao($_POST['Part_width'], 'Largura', 1, 1500);
            validarDimensao($_POST['Part_thick'], 'Espessura', 1, 500);
            
            // Validar fábrica e linha (obrigatórias)
            $fabrica = intval($_POST['Fabrica'] ?? 0);
            $linha = intval($_POST['Linha'] ?? 0);
            if ($fabrica < 1) {
                throw new Exception('A fábrica é obrigatória');
            }
            if ($linha < 1) {
                throw new Exception('A linha é obrigatória');
            }
            $chkLinha = $link->prepare("SELECT 1 FROM tbllinha WHERE linhaID = ? AND fabrica = ?");
            $chkLinha->bind_param("ii", $linha, $fabrica);
            $chkLinha->execute();
            if (!$chkLinha->get_result()->fetch_assoc()) {
                throw new Exception('A linha selecionada não pertence à fábrica indicada');
            }
            $chkLinha->close();
            
            $dados = [
                'Fabrica' => $fabrica,
                'Linha' => $linha,
                'Part_qual' => $_POST['Part_qual'],
                'Part_num' => $_POST['Part_num'],
                'Part_length' => $_POST['Part_length'],
                'Part_width' => $_POST['Part_width'],
                'Part_thick' => $_POST['Part_thick'],
                'Trav_qual' => $_POST['Trav_qual'],
                'Trav_num' => $_POST['Trav_num'],
                'Trav_length' => $_POST['Trav_length'],
                'Trav_width' => $_POST['Trav_width'],
                'Trav_thick' => $_POST['Trav_thick'],
                'Obs' => $_POST['Obs']
            ];
            
            $ids_criados = criarMultiplosMalotes($link, $dados, $quantidade);
            
            if (count($ids_criados) > 0) {
                echo json_encode(['success' => true, 'message' => $quantidade . ' malote(s) criado(s) com sucesso!', 'ids' => $ids_criados]);
            } else {
                throw new Exception('Erro ao criar malotes');
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // Avançar estado do malote
    if (isset($_POST['action']) && $_POST['action'] === 'avancar') {
        try {
            $id = $_POST['id'];
            $estadoAtual = intval($_POST['estado_atual']);
            
            $proximoEstado = $estadoAtual + 1;
            if ($proximoEstado > 7) {
                $proximoEstado = 7;
            }
            
            $stmt = $link->prepare("UPDATE tblmalotes SET Estado = ?, edited_by = ?, edited_at = NOW() WHERE MaloteID = ?");
            $stmt->bind_param("isi", $proximoEstado, $_SESSION['username'], $id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Estado atualizado com sucesso!', 'novo_estado' => $proximoEstado]);
            } else {
                throw new Exception($stmt->error);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // Anular malote
    if (isset($_POST['action']) && $_POST['action'] === 'anular') {
        try {
            $id = $_POST['id'];
            $obsAnulacao = isset($_POST['obs']) ? trim($_POST['obs']) : '';
            
            if (empty($obsAnulacao)) {
                $obsAnulacao = 'Anulado sem motivo especificado';
            }
            
            // Buscar estado atual e passaporte
            $checkStmt = $link->prepare("SELECT Estado, Passaporte FROM tblmalotes WHERE MaloteID = ?");
            $checkStmt->bind_param("i", $id);
            $checkStmt->execute();
            $result = $checkStmt->get_result();
            $malote = $result->fetch_assoc();
            $estadoAtual = $malote['Estado'];
            $passaporte = $malote['Passaporte'];
            $checkStmt->close();
            
            // Verificar se já está anulado
            if ($estadoAtual == 0) {
                echo json_encode(['success' => false, 'message' => 'Malote já está anulado!']);
                exit;
            }
            
            if (in_array($estadoAtual, [8, 9, 10])) {
                echo json_encode(['success' => false, 'message' => 'Malote carregado/faturado/pago não pode ser anulado!']);
                exit;
            }
            
            $buscarObs = $link->prepare("SELECT Obs FROM tblmalotes WHERE MaloteID = ?");
            $buscarObs->bind_param("i", $id);
            $buscarObs->execute();
            $obsAtual = $buscarObs->get_result()->fetch_assoc()['Obs'];
            $buscarObs->close();
            
            $dataAnulacao = date('d/m/Y H:i:s');
            $novaObs = "[ANULADO em $dataAnulacao] Motivo: $obsAnulacao";
            if (!empty($obsAtual)) {
                $novaObs = $obsAtual . "\n\n" . $novaObs;
            }
            
            // Definir quais campos atualizar
            // Se não tiver passaporte, remover também o lote
            if (empty($passaporte)) {
                // Sem passaporte - remove carga E lote
                $stmt = $link->prepare("UPDATE tblmalotes SET Estado = 0, Carga = NULL, Lote = NULL, Obs = ?, canceled_by = ?, canceled_at = NOW() WHERE MaloteID = ?");
                $stmt->bind_param("ssi", $novaObs, $_SESSION['username'], $id);
            } else {
                // Com passaporte - mantém o lote, remove apenas a carga
                $stmt = $link->prepare("UPDATE tblmalotes SET Estado = 0, Carga = NULL, Obs = ?, canceled_by = ?, canceled_at = NOW() WHERE MaloteID = ?");
                $stmt->bind_param("ssi", $novaObs, $_SESSION['username'], $id);
            }
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Malote anulado com sucesso!']);
            } else {
                throw new Exception($stmt->error);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // Reativar malote
    if (isset($_POST['action']) && $_POST['action'] === 'reativar') {
        try {
            $id = $_POST['id'];
            $stmt = $link->prepare("UPDATE tblmalotes SET Estado = 3, edited_by = ?, edited_at = NOW() WHERE MaloteID = ?");
            $stmt->bind_param("si", $_SESSION['username'], $id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Malote reativado com sucesso!']);
            } else {
                throw new Exception($stmt->error);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // Carregar/Despachar malote (estado 7 -> 8)
    if (isset($_POST['action']) && $_POST['action'] === 'carregar') {
        try {
            $id = $_POST['id'];
            
            $checkStmt = $link->prepare("SELECT Estado FROM tblmalotes WHERE MaloteID = ?");
            $checkStmt->bind_param("i", $id);
            $checkStmt->execute();
            $estadoAtual = $checkStmt->get_result()->fetch_assoc()['Estado'];
            
            if ($estadoAtual != 7) {
                echo json_encode(['success' => false, 'message' => 'Malote não está pronto para carregar!']);
                exit;
            }
            
            $stmt = $link->prepare("UPDATE tblmalotes SET Estado = 8, shipped_by = ?, shipped_at = NOW() WHERE MaloteID = ?");
            $stmt->bind_param("si", $_SESSION['username'], $id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Malote carregado com sucesso!']);
            } else {
                throw new Exception($stmt->error);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
}

// Parâmetros de busca e paginação
$filtros = [
    'passaporte' => $_GET['passaporte'] ?? '',
    'comprimento' => $_GET['comprimento'] ?? '',
    'largura' => $_GET['largura'] ?? '',
    'espessura' => $_GET['espessura'] ?? '',
    'lote' => $_GET['lote'] ?? '',
    'carga' => $_GET['carga'] ?? '',
    'data_inicio' => $_GET['data_inicio'] ?? '',
    'data_fim' => $_GET['data_fim'] ?? '',
    'incluir_anulados' => $_GET['incluir_anulados'] ?? '',
    'incluir_carregados' => $_GET['incluir_carregados'] ?? ''
];

$pagina = isset($_GET['pagina']) ? intval($_GET['pagina']) : 1;

$resultado = buscarMalotes($link, $filtros, $pagina, $registros_por_pagina);
$malotes = $resultado['dados'];
$total_registros = $resultado['total'];
$total_paginas = $resultado['total_paginas'];
$pagina_atual = $resultado['pagina_atual'];
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesquisar Malotes</title>
    <style>
        .filtro-bar {
            background: var(--superficie);
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .loading {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 9999;
        }
        .toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
        }
        .pagination {
            margin: 20px 0;
        }
        .info-registros {
            background: var(--superficie);
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 15px;
            font-size: 14px;
        }
        .contador-selecionados {
            background: #007bff;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 12px;
            margin-left: 10px;
        }
        .btn-primary-gradient {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
        }
        .btn-primary-gradient:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102,126,234,0.3);
        }
        
        .badge-anulado { background-color: #6c757d; color: white; padding: 5px 10px; border-radius: 5px; font-size: 11px; display: inline-block; }
        .badge-espera { background-color: #ffc107; color: #856404; padding: 5px 10px; border-radius: 5px; font-size: 11px; display: inline-block; }
        .badge-producao { background-color: #17a2b8; color: white; padding: 5px 10px; border-radius: 5px; font-size: 11px; display: inline-block; }
        .badge-produzido { background-color: #28a745; color: white; padding: 5px 10px; border-radius: 5px; font-size: 11px; display: inline-block; }
        .badge-tratamento { background-color: #20c997; color: white; padding: 5px 10px; border-radius: 5px; font-size: 11px; display: inline-block; }
        .badge-arrefecimento { background-color: #00bcd4; color: white; padding: 5px 10px; border-radius: 5px; font-size: 11px; display: inline-block; }
        .badge-fkr { background-color: #9c27b0; color: white; padding: 5px 10px; border-radius: 5px; font-size: 11px; display: inline-block; }
        .badge-pronto { background-color: #4caf50; color: white; padding: 5px 10px; border-radius: 5px; font-size: 11px; display: inline-block; }
        .badge-carregado { background-color: #ff9800; color: white; padding: 5px 10px; border-radius: 5px; font-size: 11px; display: inline-block; }
        .badge-faturado { background-color: #2196f3; color: white; padding: 5px 10px; border-radius: 5px; font-size: 11px; display: inline-block; }
        .badge-pago { background-color: #1b5e20; color: white; padding: 5px 10px; border-radius: 5px; font-size: 11px; display: inline-block; }
        
        .btn-anular { background-color: #dc3545; border: none; color: white; }
        .btn-anular:hover { background-color: #c82333; }
        .btn-carregar { background-color: #28a745; border: none; color: white; }
        .btn-carregar:hover { background-color: #218838; }
        .btn-avancar { background-color: #17a2b8; border: none; color: white; }
        .btn-avancar:hover { background-color: #138496; }
        
        .form-section {
            background: var(--superficie-2);
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .form-section h6 {
            color: var(--texto);
            margin-bottom: 15px;
            border-left: 4px solid #007bff;
            padding-left: 10px;
        }
        .required-field::after {
            content: " *";
            color: red;
        }
        .campo-comum {
            background-color: #d4edda !important;
            border-left: 3px solid #28a745;
        }
        .campo-diferente {
            background-color: #fff3cd !important;
            border-left: 3px solid #ffc107;
        }
        .info-bloco {
            background: #e7f3ff;
            border-left: 4px solid #007bff;
            padding: 10px;
            margin-bottom: 15px;
            border-radius: 5px;
        }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>
    
    <div class="main-container">
        <div class="container-fluid">
            <!-- Cabeçalho -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2><i class="fas fa-boxes"></i> Pesquisar Malotes</h2>
                    <p class="text-muted mb-0">Gestão de malotes de madeira</p>
                </div>
                <div>
                    <button class="btn btn-primary-gradient btn-lg" id="btnNovoMalote">
                        <i class="fas fa-plus-circle"></i> Novo Malote
                    </button>
                    <button class="btn btn-primary-gradient btn-lg ms-2" id="btnEditarBloco" disabled>
                        <i class="fas fa-edit"></i> Editar Selecionados
                    </button>
                </div>
            </div>
            
            <!-- Filtros -->
            <div class="filtro-bar">
                <form method="GET" class="row g-3" id="formFiltros">
                    <div class="col-md-1">
                        <label class="form-label">Passaporte</label>
                        <input type="text" class="form-control" name="passaporte" 
                               placeholder="Passaporte" value="<?php echo htmlspecialchars($filtros['passaporte']); ?>">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label">Comprimento</label>
                        <input type="number" class="form-control" name="comprimento" 
                               placeholder="mm" value="<?php echo htmlspecialchars($filtros['comprimento']); ?>">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label">Largura</label>
                        <input type="number" class="form-control" name="largura" 
                               placeholder="mm" value="<?php echo htmlspecialchars($filtros['largura']); ?>">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label">Espessura</label>
                        <input type="number" class="form-control" name="espessura" 
                               placeholder="mm" value="<?php echo htmlspecialchars($filtros['espessura']); ?>">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label">Carga</label>
                        <input type="text"
                            class="form-control"
                            name="carga"
                            placeholder="Carga"
                            value="<?php echo htmlspecialchars($filtros['carga']); ?>">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label">Lote</label>
                        <input type="text"
                            class="form-control"
                            name="lote"
                            placeholder="Lote"
                            value="<?php echo htmlspecialchars($filtros['lote']); ?>">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label">Data Início</label>
                        <input type="date" class="form-control" name="data_inicio" 
                               value="<?php echo htmlspecialchars($filtros['data_inicio']); ?>">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label">Data Fim</label>
                        <input type="date" class="form-control" name="data_fim" 
                               value="<?php echo htmlspecialchars($filtros['data_fim']); ?>">
                    </div>
                    <div class="col-md-2">
                        <br>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="incluir_anulados" id="incluir_anulados" 
                                   value="1" <?php echo isset($_GET['incluir_anulados']) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="incluir_anulados">
                                Incluir Anulados
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="incluir_carregados" id="incluir_carregados" 
                                   value="1" <?php echo isset($_GET['incluir_carregados']) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="incluir_carregados">
                                Incluir Carregados
                            </label>
                        </div>
                    </div>
                    <div class="col-md-1 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary-gradient w-100">
                            <i class="fas fa-search"></i> Buscar
                        </button>
                    </div>
                    <div class="col-md-1 d-flex align-items-end">
                        <a href="?" class="btn btn-secondary w-100">
                            <i class="fas fa-sync"></i> Limpar
                        </a>
                    </div>
                </form>
            </div>
            
            <!-- Informação de registros -->
            <div class="info-registros d-flex justify-content-between align-items-center">
                <div>
                    <i class="fas fa-chart-line"></i> 
                    Total de registros: <strong><?php echo number_format($total_registros, 0, ',', '.'); ?></strong>
                    <?php if ($total_registros > 0): ?>
                        | Mostrando página <strong><?php echo $pagina_atual; ?></strong> de <strong><?php echo $total_paginas; ?></strong>
                        | <strong><?php echo $registros_por_pagina; ?></strong> registros por página
                    <?php endif; ?>
                </div>
                <div>
                    <select id="porPagina" class="form-select form-select-sm" style="width: auto; display: inline-block;">
                        <option value="20" <?php echo $registros_por_pagina == 20 ? 'selected' : ''; ?>>20 por página</option>
                        <option value="50" <?php echo $registros_por_pagina == 50 ? 'selected' : ''; ?>>50 por página</option>
                        <option value="100" <?php echo $registros_por_pagina == 100 ? 'selected' : ''; ?>>100 por página</option>
                        <option value="200" <?php echo $registros_por_pagina == 200 ? 'selected' : ''; ?>>200 por página</option>
                    </select>
                </div>
            </div>
            
            <!-- Tabela de Dados -->
            <div class="table-container">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th><input type="checkbox" id="selectAll"></th>
                                <th>Passaporte</th>
                                <th>Madeira</th>
                                <th>Travamentos</th>
                                <th>Carga</th>
                                <th>Lote</th>
                                <th>Observações</th>
                                <th>Data criação</th>
                                <th>Estado</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($malotes && $malotes->num_rows > 0): ?>
                                <?php while ($row = $malotes->fetch_assoc()): 
                                    $carga = getCargaData($link, $row['Carga']);
                                    $cargaId = $row['Carga'];
                                    
                                    // O campo na tblmalotes chama-se 'Lote' (contém o LoteID)
                                    $loteId = $row['Lote'] ?? null;
                                    $loteNome = '';
                                    if (!empty($loteId) && is_numeric($loteId)) {
                                        $loteNome = getLoteNome($link, $loteId);
                                    }
                                    
                                    $estado = $row['Estado'];
                                    $estadoNome = getEstadoNome($link, $estado);
                                    $estadoClass = getEstadoBadgeClass($estado);
                                ?>
                                    <tr data-id="<?php echo $row['MaloteID']; ?>" class="<?php echo $estado == 0 ? 'text-muted' : ''; ?>">
                                        <td><input type="checkbox" class="row-selector" value="<?php echo $row['MaloteID']; ?>"></td>
                                        <td><?php echo !empty($row['Passaporte']) ? htmlspecialchars($row['Passaporte']) : ''; ?></td>
                                        <td><?php echo htmlspecialchars($row['Partsize']); ?></td>
                                        <td><?php echo !empty($row['Travsize']) ? htmlspecialchars($row['Travsize']) : ''; ?></td>
                                        <td>
                                            <?php if (!empty($row['Carga'])): ?>
                                                <a href="editarcarga.php?carga=<?php echo urlencode($cargaId); ?>" class="text-decoration-none">
                                                    <?php echo htmlspecialchars($carga); ?>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($loteNome)): ?>
                                                <a href="editarlote.php?loteid=<?php echo urlencode($loteId); ?>" class="text-decoration-none">
                                                    <?php echo $loteNome; ?>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['Obs']); ?></td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($row['created_at'])); ?></td>
                                        <td><span class="<?php echo $estadoClass; ?>"><?php echo htmlspecialchars($estadoNome); ?></span></td>
                                        <td>
                                            <?php if (!in_array($estado, [8, 9, 10])): ?>
                                                <button class="btn btn-sm btn-primary btn-edit" data-id="<?php echo $row['MaloteID']; ?>">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <?php if (in_array($estado, [1, 2, 3, 4, 5, 6])): ?>
                                                <button class="btn btn-sm btn-avancar" data-id="<?php echo $row['MaloteID']; ?>" data-estado="<?php echo $estado; ?>">
                                                    <i class="fas fa-arrow-right"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <?php if ($estado == 7): ?>
                                                <button class="btn btn-sm btn-carregar" data-id="<?php echo $row['MaloteID']; ?>">
                                                    <i class="fas fa-shipping-fast"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <?php if (!in_array($estado, [0, 8, 9, 10])): ?>
                                                <button class="btn btn-sm btn-danger btn-anular" data-id="<?php echo $row['MaloteID']; ?>">
                                                    <i class="fas fa-ban"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <?php if ($estado == 0): ?>
                                                <button class="btn btn-sm btn-success btn-reativar" data-id="<?php echo $row['MaloteID']; ?>">
                                                    <i class="fas fa-undo"></i>
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="10" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-2x"></i><br>
                                        Nenhum malote encontrado.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Paginação -->
            <?php if ($total_paginas > 1): ?>
            <nav aria-label="Navegação de páginas">
                <ul class="pagination justify-content-center">
                    <li class="page-item <?php echo $pagina_atual == 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['pagina' => 1])); ?>">
                            <i class="fas fa-angle-double-left"></i>
                        </a>
                    </li>
                    <li class="page-item <?php echo $pagina_atual == 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['pagina' => $pagina_atual - 1])); ?>">
                            <i class="fas fa-angle-left"></i>
                        </a>
                    </li>
                    <?php
                    $inicio = max(1, $pagina_atual - 2);
                    $fim = min($total_paginas, $pagina_atual + 2);
                    if ($inicio > 1) {
                        echo '<li class="page-item"><a class="page-link" href="?' . http_build_query(array_merge($_GET, ['pagina' => 1])) . '">1</a></li>';
                        if ($inicio > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                    }
                    for ($i = $inicio; $i <= $fim; $i++) {
                        $active = $i == $pagina_atual ? 'active' : '';
                        echo '<li class="page-item ' . $active . '"><a class="page-link" href="?' . http_build_query(array_merge($_GET, ['pagina' => $i])) . '">' . $i . '</a></li>';
                    }
                    if ($fim < $total_paginas) {
                        if ($fim < $total_paginas - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        echo '<li class="page-item"><a class="page-link" href="?' . http_build_query(array_merge($_GET, ['pagina' => $total_paginas])) . '">' . $total_paginas . '</a></li>';
                    }
                    ?>
                    <li class="page-item <?php echo $pagina_atual == $total_paginas ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['pagina' => $pagina_atual + 1])); ?>">
                            <i class="fas fa-angle-right"></i>
                        </a>
                    </li>
                    <li class="page-item <?php echo $pagina_atual == $total_paginas ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['pagina' => $total_paginas])); ?>">
                            <i class="fas fa-angle-double-right"></i>
                        </a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Modal de Edição Individual -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-edit"></i> Editar Malote</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="editForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="id" id="edit_id">
                        
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-section">
                                    <h6><i class="fas fa-info-circle"></i> Dados Gerais</h6>
                                    <div class="mb-3">
                                        <label class="form-label">Estado</label>
                                        <select class="form-control" name="Estado" id="edit_Estado">
                                            <option value="1">Em Espera</option>
                                            <option value="2">Em Produção</option>
                                            <option value="3">Produzido</option>
                                            <option value="4">Tratamento HT</option>
                                            <option value="5">Arrefecimento</option>
                                            <option value="6">Tratamento FKR</option>
                                            <option value="7">Pronto a Carregar</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Observações</label>
                                        <textarea class="form-control" name="Obs" id="edit_Obs" rows="3"></textarea>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-4">
                                <div class="form-section">
                                    <h6><i class="fas fa-tree"></i> Madeira <span class="text-danger">*</span></h6>
                                    <div class="mb-3">
                                        <label class="form-label required-field">Qualidade</label>
                                        <select class="form-control" name="Part_qual" id="edit_Part_qual" required>
                                            <option value="">Selecione...</option>
                                            <option value="1">1ª</option>
                                            <option value="2">2ª</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label required-field">Nº Peças</label>
                                        <input type="number" class="form-control" name="Part_num" id="edit_Part_num" required min="1">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label required-field">Comprimento (mm)</label>
                                        <input type="number" class="form-control" name="Part_length" id="edit_Part_length" required min="1" max="3000">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label required-field">Largura (mm)</label>
                                        <input type="number" class="form-control" name="Part_width" id="edit_Part_width" required min="1" max="1500">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label required-field">Espessura (mm)</label>
                                        <input type="number" class="form-control" name="Part_thick" id="edit_Part_thick" required min="1" max="500">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-4">
                                <div class="form-section">
                                    <h6><i class="fas fa-grip-lines"></i> Travamentos <span class="text-muted">(Opcional)</span></h6>
                                    <div class="mb-3">
                                        <label class="form-label">Qualidade</label>
                                        <select class="form-control" name="Trav_qual" id="edit_Trav_qual">
                                            <option value="">Selecione...</option>
                                            <option value="1">1ª</option>
                                            <option value="2">2ª</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Nº Peças</label>
                                        <input type="number" class="form-control" name="Trav_num" id="edit_Trav_num" min="0" value="0">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Comprimento (mm)</label>
                                        <input type="number" class="form-control" name="Trav_length" id="edit_Trav_length" min="0" max="3000">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Largura (mm)</label>
                                        <input type="number" class="form-control" name="Trav_width" id="edit_Trav_width" min="0" max="1500">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Espessura (mm)</label>
                                        <input type="number" class="form-control" name="Trav_thick" id="edit_Trav_thick" min="0" max="500">
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-12">
                                <div class="alert alert-info">
                                    <i class="fas fa-chalkboard"></i> <strong>Pré-visualização:</strong><br>
                                    Madeira: <span id="previewMadeira">-</span><br>
                                    Travamentos: <span id="previewTravamentos">-</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Salvar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal de Edição em Bloco -->
    <div class="modal fade" id="editBlocoModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title"><i class="fas fa-edit"></i> Editar em Bloco</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="editBlocoForm">
                    <div class="modal-body">
                        <div class="info-bloco" id="blocoInfo">
                            <i class="fas fa-info-circle"></i> <span id="blocoQuantidade">0</span> malote(s) selecionado(s).
                            <br><small>Campos com fundo verde são comuns a todos os registos e podem ser editados.</small>
                            <br><small>Campos com fundo amarelo têm valores diferentes e não serão alterados.</small>
                        </div>
                        
                        <input type="hidden" name="action" value="update_bloco">
                        <input type="hidden" name="ids" id="bloco_ids">
                        
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-section">
                                    <h6><i class="fas fa-info-circle"></i> Dados Gerais</h6>
                                    <div class="mb-3" id="estado_container">
                                        <label class="form-label">Estado</label>
                                        <select class="form-control" name="Estado" id="bloco_Estado">
                                            <option value="">Não alterar</option>
                                            <option value="1">Em Espera</option>
                                            <option value="2">Em Produção</option>
                                            <option value="3">Produzido</option>
                                            <option value="4">Tratamento HT</option>
                                            <option value="5">Arrefecimento</option>
                                            <option value="6">Tratamento FKR</option>
                                            <option value="7">Pronto a Carregar</option>
                                        </select>
                                        <small class="text-muted" id="bloco_Estado_info"></small>
                                    </div>
                                    <div class="mb-3" id="obs_container">
                                        <label class="form-label">Observações</label>
                                        <textarea class="form-control" name="Obs" id="bloco_Obs" rows="3"></textarea>
                                        <small class="text-muted" id="bloco_Obs_info"></small>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-4">
                                <div class="form-section">
                                    <h6><i class="fas fa-tree"></i> Madeira</h6>
                                    <div class="mb-3" id="part_qual_container">
                                        <label class="form-label">Qualidade</label>
                                        <select class="form-control" name="Part_qual" id="bloco_Part_qual">
                                            <option value="">Não alterar</option>
                                            <option value="1">1ª</option>
                                            <option value="2">2ª</option>
                                        </select>
                                        <small class="text-muted" id="bloco_Part_qual_info"></small>
                                    </div>
                                    <div class="mb-3" id="part_num_container">
                                        <label class="form-label">Nº Peças</label>
                                        <input type="number" class="form-control" name="Part_num" id="bloco_Part_num" min="1">
                                        <small class="text-muted" id="bloco_Part_num_info"></small>
                                    </div>
                                    <div class="mb-3" id="part_length_container">
                                        <label class="form-label">Comprimento (mm)</label>
                                        <input type="number" class="form-control" name="Part_length" id="bloco_Part_length" min="1" max="3000">
                                        <small class="text-muted" id="bloco_Part_length_info"></small>
                                    </div>
                                    <div class="mb-3" id="part_width_container">
                                        <label class="form-label">Largura (mm)</label>
                                        <input type="number" class="form-control" name="Part_width" id="bloco_Part_width" min="1" max="1500">
                                        <small class="text-muted" id="bloco_Part_width_info"></small>
                                    </div>
                                    <div class="mb-3" id="part_thick_container">
                                        <label class="form-label">Espessura (mm)</label>
                                        <input type="number" class="form-control" name="Part_thick" id="bloco_Part_thick" min="1" max="500">
                                        <small class="text-muted" id="bloco_Part_thick_info"></small>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-4">
                                <div class="form-section">
                                    <h6><i class="fas fa-grip-lines"></i> Travamentos</h6>
                                    <div class="mb-3" id="trav_qual_container">
                                        <label class="form-label">Qualidade</label>
                                        <select class="form-control" name="Trav_qual" id="bloco_Trav_qual">
                                            <option value="">Não alterar</option>
                                            <option value="1">1ª</option>
                                            <option value="2">2ª</option>
                                        </select>
                                        <small class="text-muted" id="bloco_Trav_qual_info"></small>
                                    </div>
                                    <div class="mb-3" id="trav_num_container">
                                        <label class="form-label">Nº Peças</label>
                                        <input type="number" class="form-control" name="Trav_num" id="bloco_Trav_num" min="0">
                                        <small class="text-muted" id="bloco_Trav_num_info"></small>
                                    </div>
                                    <div class="mb-3" id="trav_length_container">
                                        <label class="form-label">Comprimento (mm)</label>
                                        <input type="number" class="form-control" name="Trav_length" id="bloco_Trav_length" min="0" max="3000">
                                        <small class="text-muted" id="bloco_Trav_length_info"></small>
                                    </div>
                                    <div class="mb-3" id="trav_width_container">
                                        <label class="form-label">Largura (mm)</label>
                                        <input type="number" class="form-control" name="Trav_width" id="bloco_Trav_width" min="0" max="1500">
                                        <small class="text-muted" id="bloco_Trav_width_info"></small>
                                    </div>
                                    <div class="mb-3" id="trav_thick_container">
                                        <label class="form-label">Espessura (mm)</label>
                                        <input type="number" class="form-control" name="Trav_thick" id="bloco_Trav_thick" min="0" max="500">
                                        <small class="text-muted" id="bloco_Trav_thick_info"></small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-warning">Aplicar Alterações</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal de Criação -->
    <div class="modal fade" id="createModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-plus-circle"></i> Novo Malote</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="createForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="create">
                        
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-section">
                                    <h6><i class="fas fa-info-circle"></i> Dados Gerais</h6>
                                    <div class="mb-3">
                                        <label class="form-label required-field">Fábrica</label>
                                        <select class="form-control" name="Fabrica" id="create_Fabrica" required>
                                            <option value="">Selecione...</option>
                                            <?php foreach ($fabricas as $f): ?>
                                                <option value="<?php echo (int)$f['siteID']; ?>"><?php echo htmlspecialchars($f['site']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label required-field">Linha</label>
                                        <select class="form-control" name="Linha" id="create_Linha" required disabled>
                                            <option value="">Selecione a fábrica primeiro...</option>
                                            <?php foreach ($linhas as $l): ?>
                                                <option value="<?php echo (int)$l['linhaID']; ?>" data-fabrica="<?php echo (int)$l['fabrica']; ?>" hidden disabled>
                                                    <?php echo htmlspecialchars($l['linha']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label required-field">Quantidade de Malotes</label>
                                        <input type="number" class="form-control" name="PartsQty" id="create_PartsQty" min="1" value="1">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Observações</label>
                                        <textarea class="form-control" name="Obs" id="create_Obs" rows="3"></textarea>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-4">
                                <div class="form-section">
                                    <h6><i class="fas fa-tree"></i> Madeira <span class="text-danger">*</span></h6>
                                    <div class="mb-3">
                                        <label class="form-label required-field">Qualidade</label>
                                        <select class="form-control" name="Part_qual" id="create_Part_qual" required>
                                            <option value="">Selecione...</option>
                                            <option value="1">1ª</option>
                                            <option value="2">2ª</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label required-field">Nº Peças por Malote</label>
                                        <input type="number" class="form-control" name="Part_num" id="create_Part_num" required min="1">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label required-field">Comprimento (mm)</label>
                                        <input type="number" class="form-control" name="Part_length" id="create_Part_length" required min="1" max="3000">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label required-field">Largura (mm)</label>
                                        <input type="number" class="form-control" name="Part_width" id="create_Part_width" required min="1" max="1500">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label required-field">Espessura (mm)</label>
                                        <input type="number" class="form-control" name="Part_thick" id="create_Part_thick" required min="1" max="500">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-4">
                                <div class="form-section">
                                    <h6><i class="fas fa-grip-lines"></i> Travamentos <span class="text-muted">(Opcional)</span></h6>
                                    <div class="mb-3">
                                        <label class="form-label">Qualidade</label>
                                        <select class="form-control" name="Trav_qual" id="create_Trav_qual">
                                            <option value="">Selecione...</option>
                                            <option value="1">1ª</option>
                                            <option value="2">2ª</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Nº Peças</label>
                                        <input type="number" class="form-control" name="Trav_num" id="create_Trav_num" min="0" value="0">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Comprimento (mm)</label>
                                        <input type="number" class="form-control" name="Trav_length" id="create_Trav_length" min="0" max="3000">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Largura (mm)</label>
                                        <input type="number" class="form-control" name="Trav_width" id="create_Trav_width" min="0" max="1500">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Espessura (mm)</label>
                                        <input type="number" class="form-control" name="Trav_thick" id="create_Trav_thick" min="0" max="500">
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-12">
                                <div class="alert alert-info">
                                    <i class="fas fa-chalkboard"></i> <strong>Pré-visualização:</strong><br>
                                    Madeira: <span id="createPreviewMadeira">-</span><br>
                                    Travamentos: <span id="createPreviewTravamentos">-</span><br>
                                    <strong id="createPreviewQuantidade" class="text-primary"></strong>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-success">Criar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal de Anulação -->
    <div class="modal fade" id="anularModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-ban"></i> Anular Malote</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="anular_id">
                    <div class="mb-3">
                        <label class="form-label">Motivo da Anulação</label>
                        <textarea class="form-control" id="anular_obs" rows="4" placeholder="Descreva o motivo da anulação..."></textarea>
                    </div>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i> <strong>Atenção:</strong> Esta ação irá anular o malote.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-danger" id="confirmarAnular">Confirmar Anulação</button>
                </div>
            </div>
        </div>
    </div>
    
    <div class="toast-container"></div>
    <div class="loading"><div class="spinner-border text-primary" style="width: 3rem; height: 3rem;"></div></div>
    
    <script>
    let selectedIds = [];
    
    function showToast(title, message, type = 'success') {
        const bgClass = type === 'success' ? 'bg-success' : type === 'danger' ? 'bg-danger' : 'bg-warning';
        const toastHtml = `
            <div class="toast align-items-center text-white ${bgClass} border-0 show" role="alert">
                <div class="d-flex">
                    <div class="toast-body">
                        <strong>${title}</strong><br>
                        ${message}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>
        `;
        $('.toast-container').append(toastHtml);
        const toast = $('.toast').last();
        setTimeout(() => toast.fadeOut(() => toast.remove()), 5000);
    }
    
    function updateSelectedIds() {
        selectedIds = [];
        $('.row-selector:checked').each(function() {
            selectedIds.push($(this).val());
        });
        
        const count = selectedIds.length;
        $('#btnEditarBloco').prop('disabled', count < 2);
        
        if (count > 0) {
            $('#btnEditarBloco').html(`<i class="fas fa-edit"></i> Editar ${count} Selecionado(s)`);
        } else {
            $('#btnEditarBloco').html('<i class="fas fa-edit"></i> Editar Selecionados');
        }
    }
    
    function atualizarPreviewIndividual() {
        const partNum = $('#edit_Part_num').val() || 0;
        const partLength = $('#edit_Part_length').val() || 0;
        const partWidth = $('#edit_Part_width').val() || 0;
        const partThick = $('#edit_Part_thick').val() || 0;
        
        let madeiraPreview = '-';
        if (partLength > 0 && partWidth > 0 && partThick > 0) {
            madeiraPreview = `${partLength}x${partWidth}x${partThick} (${partNum} peça${partNum != 1 ? 's' : ''})`;
        }
        $('#previewMadeira').text(madeiraPreview);
        
        const travNum = $('#edit_Trav_num').val() || 0;
        const travLength = $('#edit_Trav_length').val() || 0;
        const travWidth = $('#edit_Trav_width').val() || 0;
        const travThick = $('#edit_Trav_thick').val() || 0;
        
        let travPreview = '-';
        if (travLength > 0 && travWidth > 0 && travThick > 0 && travNum > 0) {
            travPreview = `${travLength}x${travWidth}x${travThick} (${travNum} peça${travNum != 1 ? 's' : ''})`;
        } else if (travNum > 0) {
            travPreview = `${travNum} peça${travNum != 1 ? 's' : ''} (sem medidas)`;
        }
        $('#previewTravamentos').text(travPreview);
    }
    
    function atualizarPreviewCriacao() {
        const partNum = $('#create_Part_num').val() || 0;
        const partLength = $('#create_Part_length').val() || 0;
        const partWidth = $('#create_Part_width').val() || 0;
        const partThick = $('#create_Part_thick').val() || 0;
        
        let madeiraPreview = '-';
        if (partLength > 0 && partWidth > 0 && partThick > 0) {
            madeiraPreview = `${partLength}x${partWidth}x${partThick} (${partNum} peça${partNum != 1 ? 's' : ''})`;
        }
        $('#createPreviewMadeira').text(madeiraPreview);
        
        const travNum = $('#create_Trav_num').val() || 0;
        const travLength = $('#create_Trav_length').val() || 0;
        const travWidth = $('#create_Trav_width').val() || 0;
        const travThick = $('#create_Trav_thick').val() || 0;
        
        let travPreview = '-';
        if (travLength > 0 && travWidth > 0 && travThick > 0 && travNum > 0) {
            travPreview = `${travLength}x${travWidth}x${travThick} (${travNum} peça${travNum != 1 ? 's' : ''})`;
        } else if (travNum > 0) {
            travPreview = `${travNum} peça${travNum != 1 ? 's' : ''} (sem medidas)`;
        }
        $('#createPreviewTravamentos').text(travPreview);
        
        const qty = $('#create_PartsQty').val() || 1;
        $('#createPreviewQuantidade').text(`Serão criados ${qty} malote${qty != 1 ? 's' : ''} com estas características.`);
    }
    
    // Filtra as linhas disponíveis conforme a fábrica escolhida
    function filtrarLinhasPorFabrica() {
        const fab = $('#create_Fabrica').val();
        const $linha = $('#create_Linha');
        $linha.val('');
        $linha.find('option[data-fabrica]').each(function() {
            const mostrar = fab !== '' && String($(this).data('fabrica')) === String(fab);
            $(this).prop('hidden', !mostrar).prop('disabled', !mostrar);
        });
        $linha.prop('disabled', fab === '');
        $linha.find('option:first').text(fab === '' ? 'Selecione a fábrica primeiro...' : 'Selecione...');
    }
    
    function carregarEdicaoBloco() {
        if (selectedIds.length < 2) {
            showToast('Aviso!', 'Selecione pelo menos 2 malotes para edição em bloco', 'warning');
            return;
        }
        
        $('.loading').show();
        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: { action: 'get_malotes_bloco', ids: selectedIds },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function(response) {
                $('.loading').hide();
                if (response.success) {
                    $('#bloco_ids').val(JSON.stringify(selectedIds));
                    $('#blocoQuantidade').text(response.quantidade);
                    
                    const campos = ['Estado', 'Obs', 'Part_qual', 'Part_num', 'Part_length', 'Part_width', 'Part_thick', 
                                   'Trav_qual', 'Trav_num', 'Trav_length', 'Trav_width', 'Trav_thick'];
                    
                    campos.forEach(campo => {
                        const campoInfo = response.campos_comuns[campo];
                        const $input = $(`#bloco_${campo}`);
                        const $info = $(`#bloco_${campo}_info`);
                        const $container = $(`#${campo}_container`);
                        
                        if (campoInfo && campoInfo.comum) {
                            $container.removeClass('campo-diferente').addClass('campo-comum');
                            
                            let valorDisplay = campoInfo.valor_texto || '(vazio)';
                            if (campoInfo.aviso) {
                                $info.html(`<span class="text-info"><i class="fas fa-info-circle"></i> ${campoInfo.aviso}<br>Valor comum: ${valorDisplay}</span>`);
                            } else {
                                $info.html(`<span class="text-success"><i class="fas fa-check-circle"></i> Valor comum: ${valorDisplay}</span>`);
                            }
                            
                            if (campo === 'Estado' && campoInfo.valor) {
                                $input.val(campoInfo.valor);
                            } else {
                                $input.val('');
                            }
                            $input.prop('disabled', false);
                        } else {
                            $container.removeClass('campo-comum').addClass('campo-diferente');
                            
                            if (campoInfo && campoInfo.valores_texto) {
                                const valoresUnicos = [...new Set(campoInfo.valores_texto)];
                                const maxShow = 3;
                                let displayValores = valoresUnicos.slice(0, maxShow).join(', ');
                                if (valoresUnicos.length > maxShow) {
                                    displayValores += ` e mais ${valoresUnicos.length - maxShow}`;
                                }
                                $info.html(`<span class="text-warning"><i class="fas fa-exclamation-triangle"></i> Valores diferentes: ${displayValores}</span>`);
                            } else {
                                $info.html(`<span class="text-warning"><i class="fas fa-exclamation-triangle"></i> Valores diferentes entre os registos</span>`);
                            }
                            
                            $input.val('');
                            $input.prop('disabled', false);
                        }
                    });
                    
                    $('#editBlocoModal').modal('show');
                } else {
                    showToast('Erro!', response.message, 'danger');
                }
            },
            error: function() {
                $('.loading').hide();
                showToast('Erro!', 'Erro ao carregar dados para edição em bloco.', 'danger');
            }
        });
    }
    
    // Usando delegação de eventos para elementos dinâmicos
    $(document).on('click', '.btn-edit', function() {
        var id = $(this).data('id');
        console.log('Editando malote ID:', id);
        
        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: { action: 'get_malote', id: id },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function(data) {
                console.log('Dados recebidos:', data);
                
                if (data.success) {
                    $('#edit_id').val(data.dados.MaloteID);
                    $('#edit_Estado').val(data.dados.Estado);
                    $('#edit_Part_qual').val(data.dados.Part_qual);
                    $('#edit_Part_num').val(data.dados.Part_num);
                    $('#edit_Part_length').val(data.dados.Part_length);
                    $('#edit_Part_width').val(data.dados.Part_width);
                    $('#edit_Part_thick').val(data.dados.Part_thick);
                    $('#edit_Trav_qual').val(data.dados.Trav_qual);
                    $('#edit_Trav_num').val(data.dados.Trav_num);
                    $('#edit_Trav_length').val(data.dados.Trav_length);
                    $('#edit_Trav_width').val(data.dados.Trav_width);
                    $('#edit_Trav_thick').val(data.dados.Trav_thick);
                    $('#edit_Obs').val(data.dados.Obs);
                    
                    console.log('Estado carregado:', data.dados.Estado);
                    console.log('Estado no select:', $('#edit_Estado').val());
                    
                    atualizarPreviewIndividual();
                    $('#editModal').modal('show');
                } else {
                    showToast('Erro!', data.message, 'danger');
                }
            },
            error: function(xhr, status, error) {
                console.log('Erro:', xhr.responseText);
                showToast('Erro!', 'Erro ao carregar dados.', 'danger');
            }
        });
    });
    
    $(document).on('click', '.btn-avancar', function() {
        var id = $(this).data('id');
        var estadoAtual = $(this).data('estado');
        
        var estadoNome = '';
        switch(parseInt(estadoAtual)) {
            case 1: estadoNome = 'Em Espera para Em Produção'; break;
            case 2: estadoNome = 'Em Produção para Produzido'; break;
            case 3: estadoNome = 'Produzido para Tratamento HT'; break;
            case 4: estadoNome = 'Tratamento HT para Arrefecimento'; break;
            case 5: estadoNome = 'Arrefecimento para Tratamento FKR'; break;
            case 6: estadoNome = 'Tratamento FKR para Pronto a Carregar'; break;
            default: estadoNome = 'avançar';
        }
        
        if (confirm(`Deseja passar de "${estadoNome}"?`)) {
            $('.loading').show();
            $.ajax({
                url: window.location.href,
                method: 'POST',
                data: { action: 'avancar', id: id, estado_atual: estadoAtual },
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    $('.loading').hide();
                    if (response.success) {
                        showToast('Sucesso!', response.message, 'success');
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        showToast('Erro!', response.message, 'danger');
                    }
                },
                error: function() {
                    $('.loading').hide();
                    showToast('Erro!', 'Erro ao avançar estado.', 'danger');
                }
            });
        }
    });
    
    $(document).on('click', '.btn-carregar', function() {
        var id = $(this).data('id');
        if (confirm('Confirmar carregamento deste malote?')) {
            $('.loading').show();
            $.ajax({
                url: window.location.href,
                method: 'POST',
                data: { action: 'carregar', id: id },
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    $('.loading').hide();
                    if (response.success) {
                        showToast('Sucesso!', response.message, 'success');
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        showToast('Erro!', response.message, 'danger');
                    }
                },
                error: function() {
                    $('.loading').hide();
                    showToast('Erro!', 'Erro ao carregar malote.', 'danger');
                }
            });
        }
    });
    
    $(document).on('click', '.btn-anular', function() {
        var id = $(this).data('id');
        $('#anular_id').val(id);
        $('#anular_obs').val('');
        $('#anularModal').modal('show');
    });
    
    $('#confirmarAnular').on('click', function() {
        var id = $('#anular_id').val();
        var obs = $('#anular_obs').val();
        
        if (!obs.trim()) {
            showToast('Aviso!', 'Por favor, indique o motivo da anulação', 'warning');
            return;
        }
        
        $('.loading').show();
        $('#anularModal').modal('hide');
        
        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: { action: 'anular', id: id, obs: obs },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function(response) {
                $('.loading').hide();
                if (response.success) {
                    showToast('Sucesso!', response.message, 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showToast('Erro!', response.message, 'danger');
                }
            },
            error: function() {
                $('.loading').hide();
                showToast('Erro!', 'Erro ao anular malote.', 'danger');
            }
        });
    });
    
    $(document).on('click', '.btn-reativar', function() {
        var id = $(this).data('id');
        if (confirm('Tem certeza que deseja reativar este malote?')) {
            $('.loading').show();
            $.ajax({
                url: window.location.href,
                method: 'POST',
                data: { action: 'reativar', id: id },
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    $('.loading').hide();
                    if (response.success) {
                        showToast('Sucesso!', response.message, 'success');
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        showToast('Erro!', response.message, 'danger');
                    }
                },
                error: function() {
                    $('.loading').hide();
                    showToast('Erro!', 'Erro ao reativar malote.', 'danger');
                }
            });
        }
    });
    
    $(document).ready(function() {
        $('#selectAll').on('change', function() {
            const isChecked = $(this).prop('checked');
            $('.row-selector').prop('checked', isChecked);
            updateSelectedIds();
        });
        
        $(document).on('change', '.row-selector', function() {
            updateSelectedIds();
            const allChecked = $('.row-selector:checked').length === $('.row-selector').length;
            $('#selectAll').prop('checked', allChecked);
        });
        
        $('#edit_Part_num, #edit_Part_length, #edit_Part_width, #edit_Part_thick, #edit_Trav_num, #edit_Trav_length, #edit_Trav_width, #edit_Trav_thick').on('input change', atualizarPreviewIndividual);
        $('#create_Part_num, #create_Part_length, #create_Part_width, #create_Part_thick, #create_Trav_num, #create_Trav_length, #create_Trav_width, #create_Trav_thick, #create_PartsQty').on('input change', atualizarPreviewCriacao);
        
        $('#create_Fabrica').on('change', filtrarLinhasPorFabrica);
        
        $('#porPagina').change(function() {
            var porPagina = $(this).val();
            var url = new URL(window.location.href);
            url.searchParams.set('por_pagina', porPagina);
            url.searchParams.set('pagina', 1);
            window.location.href = url.toString();
        });
        
        $('#btnNovoMalote').click(function() {
            $('#createForm')[0].reset();
            $('#create_PartsQty').val('1');
            $('#create_Trav_num').val('0');
            filtrarLinhasPorFabrica();
            atualizarPreviewCriacao();
            $('#createModal').modal('show');
        });
        
        $('#btnEditarBloco').click(function() {
            carregarEdicaoBloco();
        });
        
        $('#editForm').submit(function(e) {
            e.preventDefault();
            
            // Validar campos obrigatórios
            if (!$('#edit_Part_qual').val()) {
                showToast('Erro!', 'Qualidade da madeira é obrigatória', 'danger');
                return false;
            }
            if (!$('#edit_Part_num').val() || $('#edit_Part_num').val() <= 0) {
                showToast('Erro!', 'Número de peças é obrigatório', 'danger');
                return false;
            }
            if (!$('#edit_Part_length').val() || $('#edit_Part_length').val() <= 0) {
                showToast('Erro!', 'Comprimento da madeira é obrigatório', 'danger');
                return false;
            }
            if (!$('#edit_Part_width').val() || $('#edit_Part_width').val() <= 0) {
                showToast('Erro!', 'Largura da madeira é obrigatória', 'danger');
                return false;
            }
            if (!$('#edit_Part_thick').val() || $('#edit_Part_thick').val() <= 0) {
                showToast('Erro!', 'Espessura da madeira é obrigatória', 'danger');
                return false;
            }
            
            $('.loading').show();
            
            // Criar objeto com todos os dados
            var formData = {
                action: 'update',
                id: $('#edit_id').val(),
                Estado: $('#edit_Estado').val(),
                Part_qual: $('#edit_Part_qual').val(),
                Part_num: $('#edit_Part_num').val(),
                Part_length: $('#edit_Part_length').val(),
                Part_width: $('#edit_Part_width').val(),
                Part_thick: $('#edit_Part_thick').val(),
                Trav_qual: $('#edit_Trav_qual').val(),
                Trav_num: $('#edit_Trav_num').val(),
                Trav_length: $('#edit_Trav_length').val(),
                Trav_width: $('#edit_Trav_width').val(),
                Trav_thick: $('#edit_Trav_thick').val(),
                Obs: $('#edit_Obs').val()
            };
            
            console.log('Enviando dados:', formData);
            
            $.ajax({
                url: window.location.href,
                method: 'POST',
                data: formData,
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    $('.loading').hide();
                    if (response.success) {
                        showToast('Sucesso!', response.message, 'success');
                        $('#editModal').modal('hide');
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        showToast('Erro!', response.message, 'danger');
                    }
                },
                error: function(xhr, status, error) {
                    $('.loading').hide();
                    console.log('Erro AJAX:', xhr.responseText);
                    showToast('Erro!', 'Erro ao salvar as alterações. Verifique o console.', 'danger');
                }
            });
        });
        
        $('#editBlocoForm').submit(function(e) {
            e.preventDefault();
            
            $('.loading').show();
            
            const ids = $('#bloco_ids').val();
            const dados = {};
            
            const estado = $('#bloco_Estado').val();
            if (estado !== '' && estado !== null) {
                dados.Estado = estado;
            }
            
            const obs = $('#bloco_Obs').val();
            if (obs !== '' && obs !== null) {
                dados.Obs = obs;
            }
            
            const part_qual = $('#bloco_Part_qual').val();
            if (part_qual !== '' && part_qual !== null) {
                dados.Part_qual = part_qual;
            }
            
            const part_num = $('#bloco_Part_num').val();
            if (part_num !== '' && part_num !== null) {
                dados.Part_num = part_num;
            }
            
            const part_length = $('#bloco_Part_length').val();
            if (part_length !== '' && part_length !== null) {
                dados.Part_length = part_length;
            }
            
            const part_width = $('#bloco_Part_width').val();
            if (part_width !== '' && part_width !== null) {
                dados.Part_width = part_width;
            }
            
            const part_thick = $('#bloco_Part_thick').val();
            if (part_thick !== '' && part_thick !== null) {
                dados.Part_thick = part_thick;
            }
            
            const trav_qual = $('#bloco_Trav_qual').val();
            if (trav_qual !== '' && trav_qual !== null) {
                dados.Trav_qual = trav_qual;
            }
            
            const trav_num = $('#bloco_Trav_num').val();
            if (trav_num !== '' && trav_num !== null) {
                dados.Trav_num = trav_num;
            }
            
            const trav_length = $('#bloco_Trav_length').val();
            if (trav_length !== '' && trav_length !== null) {
                dados.Trav_length = trav_length;
            }
            
            const trav_width = $('#bloco_Trav_width').val();
            if (trav_width !== '' && trav_width !== null) {
                dados.Trav_width = trav_width;
            }
            
            const trav_thick = $('#bloco_Trav_thick').val();
            if (trav_thick !== '' && trav_thick !== null) {
                dados.Trav_thick = trav_thick;
            }
            
            if (Object.keys(dados).length === 0) {
                $('.loading').hide();
                showToast('Aviso!', 'Nenhum campo para atualizar', 'warning');
                return;
            }
            
            $.ajax({
                url: window.location.href,
                method: 'POST',
                data: { action: 'update_bloco', ids: ids, dados: JSON.stringify(dados) },
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    $('.loading').hide();
                    if (response.success) {
                        showToast('Sucesso!', response.message, 'success');
                        $('#editBlocoModal').modal('hide');
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        showToast('Erro!', response.message, 'danger');
                    }
                },
                error: function(xhr, status, error) {
                    $('.loading').hide();
                    console.log('Erro AJAX:', xhr.responseText);
                    showToast('Erro!', 'Erro ao salvar as alterações. Verifique o console.', 'danger');
                }
            });
        });
        
        $('#createForm').submit(function(e) {
            e.preventDefault();
            
            if (!$('#create_Fabrica').val()) {
                showToast('Erro!', 'A fábrica é obrigatória', 'danger');
                return false;
            }
            if (!$('#create_Linha').val()) {
                showToast('Erro!', 'A linha é obrigatória', 'danger');
                return false;
            }
            if (!$('#create_Part_qual').val()) {
                showToast('Erro!', 'Qualidade da madeira é obrigatória', 'danger');
                return false;
            }
            if (!$('#create_Part_num').val() || $('#create_Part_num').val() <= 0) {
                showToast('Erro!', 'Número de peças por malote é obrigatório', 'danger');
                return false;
            }
            if (!$('#create_Part_length').val() || $('#create_Part_length').val() <= 0) {
                showToast('Erro!', 'Comprimento da madeira é obrigatório', 'danger');
                return false;
            }
            if (!$('#create_Part_width').val() || $('#create_Part_width').val() <= 0) {
                showToast('Erro!', 'Largura da madeira é obrigatória', 'danger');
                return false;
            }
            if (!$('#create_Part_thick').val() || $('#create_Part_thick').val() <= 0) {
                showToast('Erro!', 'Espessura da madeira é obrigatória', 'danger');
                return false;
            }
            
            const qty = $('#create_PartsQty').val();
            if (!qty || qty < 1) {
                showToast('Erro!', 'Quantidade de malotes deve ser pelo menos 1', 'danger');
                return false;
            }
            
            $('.loading').show();
            const formData = $(this).serialize() + '&action=create';
            
            $.ajax({
                url: window.location.href,
                method: 'POST',
                data: formData,
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    $('.loading').hide();
                    if (response.success) {
                        showToast('Sucesso!', response.message, 'success');
                        $('#createModal').modal('hide');
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        showToast('Erro!', response.message, 'danger');
                    }
                },
                error: function() {
                    $('.loading').hide();
                    showToast('Erro!', 'Erro ao criar malotes.', 'danger');
                }
            });
        });
    });
    </script>
</body>
</html>