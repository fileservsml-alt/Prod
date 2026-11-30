<?php
require_once dirname(__DIR__) . '/config.php';

///////////////////////////////
// Constantes de estado
///////////////////////////////

class EstadoMalote {
    const EM_PRODUCAO = 1;
    const PRODUZIDO = 2;
    const AGUARDANDO_HT = 3;
    const EM_HT = 4;
    const HT_CONCLUIDO_DIA_1 = 5;
    const HT_CONCLUIDO_DIA_2 = 6;
    const FINALIZADO = 7;
}

class EstadoCarga {
    const EM_PRODUCAO = 1;
    const PRODUZIDA = 2;
    const AGUARDANDO_PASSAPORTES = 3;
    const EM_HT = 4;
    const HT_CONCLUIDO_DIA_1 = 5;
    const HT_CONCLUIDO_DIA_2 = 6;
    const FINALIZADO = 7;
}

///////////////////////////////
// Funções de banco de dados
///////////////////////////////

function updateCargaEstado($link, $cargaid, $estado) {
    $sql = "UPDATE tblcargas SET Estado = ? WHERE CargasID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("ii", $estado, $cargaid);
    $stmt->execute();
    $stmt->close();
}

function updateMaloteEstado($link, $maloteid, $estado) {
    $sql = "UPDATE tblmalotes SET Estado = ? WHERE MaloteID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("ii", $estado, $maloteid);
    $stmt->execute();
    $stmt->close();
}

function getMalotesParaProcessar($link) {
    // Busca malotes em estado 4 (EM_HT) que têm lote
    // Verifica se a carga associada tem HT = 1 (se tiver carga)
    // Malotes sem carga (Carga IS NULL) também são processados
   $sql = "SELECT m.MaloteID,
               m.Estado,
               m.Lote,
               m.Carga,
               m.Passaporte,
               l.Data AS DataLote,
               c.HT AS CargaHT
        FROM tblmalotes m
        INNER JOIN tbllotes l ON m.Lote = l.LoteID
        LEFT JOIN tblcargas c ON m.Carga = c.CargasID
        WHERE m.Lote IS NOT NULL
          AND (
                (
                    m.Estado IN (4,5)
                    AND (m.Carga IS NULL OR c.HT = 1)
                )
                OR
                (
                    m.Estado = 6
                    AND m.Carga IS NULL
                )
          )";
    
    $stmt = $link->prepare($sql);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
    return $result;
}

function getCargasParaProcessar($link) {
    // Apenas cargas com estado 3, 4, 5, 6 ou 7
    // E apenas cargas com HT = 1
    $sql = "SELECT c.CargasID, c.Estado, c.HT,
                   COUNT(m.MaloteID) as total_malotes,
                   SUM(CASE WHEN m.Passaporte IS NOT NULL AND m.Passaporte != '' THEN 1 ELSE 0 END) as com_passaporte,
                   MIN(m.Estado) as menor_estado_malote,
                   MAX(CASE WHEN m.Estado = 7 THEN 1 ELSE 0 END) as tem_malote_estado_7,
                   COUNT(CASE WHEN m.Estado = 7 THEN 1 ELSE NULL END) as total_malotes_estado_7
            FROM tblcargas c
            LEFT JOIN tblmalotes m ON c.CargasID = m.Carga
            WHERE c.Estado IN (3, 4, 5, 6, 7)  -- Incluído estado 7
            AND c.HT = 1  -- Só processa cargas com HT = 1
            GROUP BY c.CargasID, c.Estado, c.HT";
    
    $stmt = $link->prepare($sql);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
    return $result;
}

///////////////////////////////
// Lógica de negócio
///////////////////////////////

function calcularNovoEstadoMalote($dataLote, $hoje, $temCarga) {
    $dataLoteObj = new DateTime($dataLote);
    
    // Ajusta para meia-noite para comparar apenas datas
    $dataLoteObj->setTime(0, 0, 0);
    $hojeObj = clone $hoje;
    $hojeObj->setTime(0, 0, 0);
    
    // Se data do lote é futura, não processa
    if ($dataLoteObj > $hojeObj) {
        return null;
    }
    
    // Calcula dias de forma precisa (propriedade 'days' é mais confiável)
    $intervalo = $dataLoteObj->diff($hojeObj);
    $diasPassados = $intervalo->days;
    
    // Nunca atribui estado 4! Apenas 5, 6 e 7
    if ($diasPassados >= 3) {
        // 3+ dias após data do lote
        return $temCarga ? EstadoMalote::HT_CONCLUIDO_DIA_2 : EstadoMalote::FINALIZADO;
    } elseif ($diasPassados == 2) {
        // Exatamente 2 dias após data do lote
        return EstadoMalote::HT_CONCLUIDO_DIA_2; // Estado 6
    } elseif ($diasPassados == 1) {
        // Exatamente 1 dia após data do lote
        return EstadoMalote::HT_CONCLUIDO_DIA_1; // Estado 5
    }
    
    // Se está no mesmo dia (diasPassados == 0), mantém estado atual
    return null;
}

function processarMalote($link, $maloteData, $hoje) {
    $temCarga = !empty($maloteData['Carga']);
    
    // Se tem carga mas a carga tem HT=0, não processa
    if ($temCarga && $maloteData['CargaHT'] == 0) {
        return null;
    }
    
    $novoEstado = calcularNovoEstadoMalote(
        $maloteData['DataLote'],
        $hoje,
        $temCarga
    );
    
    // Só atualiza se:
    // 1. Novo estado foi calculado
    // 2. É diferente do atual
    // 3. NUNCA é estado 4
    if ($novoEstado !== null && 
        $novoEstado != $maloteData['Estado'] && 
        $novoEstado != EstadoMalote::EM_HT) {
        
        updateMaloteEstado($link, $maloteData['MaloteID'], $novoEstado);
        
        return [
            'malote_id' => $maloteData['MaloteID'],
            'estado_anterior' => $maloteData['Estado'],
            'estado_novo' => $novoEstado,
            'carga_id' => $maloteData['Carga'],
            'data_lote' => $maloteData['DataLote'],
            'dias_passados' => (new DateTime($maloteData['DataLote']))->diff($hoje)->format('%a')
        ];
    }
    
    return null;
}

function processarCarga($link, $cargaData) {
    // Cargas com HT = 0 não são tratadas (já filtrado na query)
    
    $novoEstado = null;
    
    // NOVA REGRA: Verificar se todos os malotes estão com estado 7
    if ($cargaData['total_malotes'] > 0 && 
        $cargaData['total_malotes'] == $cargaData['total_malotes_estado_7']) {
        // Todos os malotes estão com estado 7
        $novoEstado = EstadoCarga::FINALIZADO; // Estado 7
    } elseif ($cargaData['total_malotes'] > 0) {
        // REGRA: Independente de ter ou não passaporte, 
        // a carga assume o estado do malote mais atrasado
        $novoEstado = $cargaData['menor_estado_malote'];
        
        // Garante que o estado nunca é menor que 3
        if ($novoEstado < EstadoCarga::AGUARDANDO_PASSAPORTES) {
            $novoEstado = EstadoCarga::AGUARDANDO_PASSAPORTES;
        }
        
        // Garante que o estado nunca é maior que 6 (exceto quando todos são 7)
        if ($novoEstado > EstadoCarga::HT_CONCLUIDO_DIA_2) {
            $novoEstado = EstadoCarga::HT_CONCLUIDO_DIA_2;
        }
    } else {
        // Se não tem malotes, mantém estado 3
        $novoEstado = EstadoCarga::AGUARDANDO_PASSAPORTES;
    }
    
    // Só atualiza se o novo estado for diferente do atual
    if ($novoEstado !== null && $novoEstado != $cargaData['Estado']) {
        updateCargaEstado($link, $cargaData['CargasID'], $novoEstado);
        
        return [
            'carga_id' => $cargaData['CargasID'],
            'estado_anterior' => $cargaData['Estado'],
            'estado_novo' => $novoEstado,
            'ht' => $cargaData['HT'],
            'total_malotes' => $cargaData['total_malotes'],
            'com_passaporte' => $cargaData['com_passaporte'],
            'menor_estado_malote' => $cargaData['menor_estado_malote'],
            'total_malotes_estado_7' => $cargaData['total_malotes_estado_7']
        ];
    }
    
    return null;
}

///////////////////////////////
// Execução principal
///////////////////////////////

function executarScript($link) {
    $hoje = new DateTime();
    $log = [
        'data_execucao' => $hoje->format('Y-m-d H:i:s'),
        'malotes_processados' => 0,
        'malotes_atualizados' => [],
        'cargas_processadas' => 0,
        'cargas_atualizadas' => [],
        'erros' => []
    ];
    
    try {
        // ETAPA 1: Processar malotes em HT (estado 4)
        echo "Processando malotes...\n";
        $malotes = getMalotesParaProcessar($link);
        
        while ($malote = $malotes->fetch_assoc()) {
            $log['malotes_processados']++;
            $resultado = processarMalote($link, $malote, $hoje);
            
            if ($resultado) {
                $log['malotes_atualizados'][] = $resultado;
            }
        }
        
        // ETAPA 2: Processar todas as cargas elegíveis (estados 3,4,5,6 com HT=1)
        echo "Processando cargas...\n";
        $cargas = getCargasParaProcessar($link);
        
        while ($carga = $cargas->fetch_assoc()) {
            $log['cargas_processadas']++;
            $resultado = processarCarga($link, $carga);
            
            if ($resultado) {
                $log['cargas_atualizadas'][] = $resultado;
            }
        }
        
        return $log;
        
    } catch (Exception $e) {
        $log['erros'][] = [
            'mensagem' => $e->getMessage(),
            'arquivo' => $e->getFile(),
            'linha' => $e->getLine()
        ];
        throw $e;
    }
}

///////////////////////////////
// Funções de debug (remover em produção)
///////////////////////////////

function debugEstadoCargas($link) {
    echo "\n=== DEBUG: ESTADO DAS CARGAS ===\n";
    $sql = "SELECT CargasID, Estado, HT FROM tblcargas WHERE Estado IN (3,4,5,6,7) ORDER BY Estado DESC";
    $result = $link->query($sql);
    while ($row = $result->fetch_assoc()) {
        echo "Carga {$row['CargasID']}: Estado={$row['Estado']}, HT={$row['HT']}\n";
    }
}

function debugEstadoMalotes($link) {
    echo "\n=== DEBUG: ESTADO DOS MALOTES ===\n";
    $sql = "SELECT MaloteID, Estado, Carga, Lote FROM tblmalotes WHERE Estado IN (4,5,6,7) ORDER BY Estado DESC";
    $result = $link->query($sql);
    while ($row = $result->fetch_assoc()) {
        $cargaInfo = $row['Carga'] ? "Carga={$row['Carga']}" : "Sem carga";
        echo "Malote {$row['MaloteID']}: Estado={$row['Estado']}, $cargaInfo, Lote={$row['Lote']}\n";
    }
}

///////////////////////////////
// Execução
///////////////////////////////

try {
    echo "=== INÍCIO DO SCRIPT DE ATUALIZAÇÃO HT ===\n";
    echo "Data/Hora: " . date('Y-m-d H:i:s') . "\n\n";
    
    // Debug: estado inicial
    debugEstadoCargas($link);
    debugEstadoMalotes($link);
    
    // Executa o script principal
    $resultado = executarScript($link);
    
    echo "\n=== RESULTADO ===\n";
    echo "Malotes processados: {$resultado['malotes_processados']}\n";
    echo "Malotes atualizados: " . count($resultado['malotes_atualizados']) . "\n";
    echo "Cargas processadas: {$resultado['cargas_processadas']}\n";
    echo "Cargas atualizadas: " . count($resultado['cargas_atualizadas']) . "\n";
    
    // Mostra detalhes das atualizações
    if (count($resultado['malotes_atualizados']) > 0) {
        echo "\n=== MALOTES ATUALIZADOS ===\n";
        foreach ($resultado['malotes_atualizados'] as $atualizacao) {
            $cargaStr = $atualizacao['carga_id'] ? " (Carga {$atualizacao['carga_id']})" : " (Sem carga)";
            echo "Malote {$atualizacao['malote_id']}{$cargaStr}: Estado {$atualizacao['estado_anterior']} → {$atualizacao['estado_novo']} ";
            echo "(Lote: {$atualizacao['data_lote']}, Dias: {$atualizacao['dias_passados']})\n";
        }
    }
    
    if (count($resultado['cargas_atualizadas']) > 0) {
        echo "\n=== CARGAS ATUALIZADAS ===\n";
        foreach ($resultado['cargas_atualizadas'] as $atualizacao) {
            echo "Carga {$atualizacao['carga_id']}: Estado {$atualizacao['estado_anterior']} → {$atualizacao['estado_novo']} ";
            echo "(HT={$atualizacao['ht']}, Malotes={$atualizacao['total_malotes']}, ";
            echo "Passaportes={$atualizacao['com_passaporte']}, ";
            echo "Menor estado malote={$atualizacao['menor_estado_malote']}";
            if (isset($atualizacao['total_malotes_estado_7'])) {
                echo ", Malotes estado 7={$atualizacao['total_malotes_estado_7']}";
            }
            echo ")\n";
        }
    }
    
    // Debug: estado final
    debugEstadoCargas($link);
    debugEstadoMalotes($link);
    
    if (count($resultado['erros']) > 0) {
        echo "\n=== ERROS ===\n";
        foreach ($resultado['erros'] as $erro) {
            echo "Erro: {$erro['mensagem']}\n";
        }
    }
    
    echo "\n=== SCRIPT CONCLUÍDO ===\n";
    
} catch (Exception $e) {
    echo "ERRO CRÍTICO: " . $e->getMessage() . "\n";
    echo "Arquivo: " . $e->getFile() . " (Linha " . $e->getLine() . ")\n";
    error_log("ERRO SCRIPT HT: " . $e->getMessage() . 
              " em " . $e->getFile() . " linha " . $e->getLine());
}
?>