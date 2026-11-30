<?php
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/whatsapp.php';

function converterLinhaProducao($fabricaExterna, $linhaExterna) {
    // Mapeamento fixo baseado na sua descrição:
    // - Sua fábrica 1 tem linhas 1,2,3 (IDs 1,2,3)
    // - Sua fábrica 2 tem linhas 1,2,3 (IDs 4,5,6)
    $mapeamento = [
        1 => [1 => 1, 2 => 2, 3 => 3], // Fábrica 1
        2 => [1 => 4, 2 => 5, 3 => 6, 4 => 7]  // Fábrica 2
    ];
    
    // Verifica se os valores existem no mapeamento
    if (isset($mapeamento[$fabricaExterna][$linhaExterna])) {
        return $mapeamento[$fabricaExterna][$linhaExterna];
    }
    
    // Retorna um valor padrão (pode ajustar conforme necessário)
    return 1;
}

// Função para construir as strings de tamanho
function buildSizeStrings($row) {
    return [
        'partsize' => ($row['part_qual'] == 1)
            ? "{$row['part_num']}p {$row['part_length']}X{$row['part_width']}X{$row['part_thick']}"
            : "{$row['part_num']}p {$row['part_length']}X{$row['part_width']}X{$row['part_thick']} {$row['part_qual']}ª",
        
        'travsize' => ($row['trav_num'] == 0)
            ? "" // String vazia (não NULL)
            : (($row['trav_qual'] == 1)
                ? "{$row['trav_num']}p {$row['trav_length']}X{$row['trav_width']}X{$row['trav_thick']}"
                : "{$row['trav_num']}p {$row['trav_length']}X{$row['trav_width']}X{$row['trav_thick']} {$row['trav_qual']}ª"),
        
        'mal_partsize' => "{$row['part_length']}X{$row['part_width']}X{$row['part_thick']} {$row['part_qual']}ª",
        'mal_travsize' => ($row['trav_num'] > 0) ? "{$row['trav_length']}X{$row['trav_width']}X{$row['trav_thick']} {$row['trav_qual']}ª" : "",
        'medida_part' => "{$row['part_length']}X{$row['part_width']}X{$row['part_thick']}",
        'medida_trav' => ($row['trav_num'] > 0) ? "{$row['trav_length']}X{$row['trav_width']}X{$row['trav_thick']}" : ""
    ];
}

// Função para ajustar a qualidade dos travamentos conforme a NPROD
function ajustarQualidadeTravamentos(&$row, $trav_qual_nprod) {
    // Se a NPROD especifica qualidade 2 para travamentos, atualiza
    if ($trav_qual_nprod == 2 && $row['trav_num'] > 0) {
        $row['trav_qual'] = 2;
    }
}

// Função para processar cancelamento de malote
function processCancelamento($link, $linknet, $id, $partsize, $travsize) {
    $currentTime = date('Y-m-d H:i:s.v');
    $update_destino_sql = "UPDATE tblmalotes 
                            SET Estado = 0, Carga = NULL, Lote = NULL, Nprod = NULL, Obs = 'Cancelado pelo Sistema', canceled_at = ?, canceled_by = 'Sistema'
                            WHERE Partsize_original = ? 
                            AND Travsize_original = ? 
                            AND (Estado = 3 OR Estado = 6)
                            AND DATE(created_at) = CURDATE()
                            ORDER BY MaloteID DESC 
                            LIMIT 1";
    $stmt = $link->prepare($update_destino_sql);
    $stmt->bind_param("sss", $currentTime, $partsize, $travsize);
    
    if ($stmt->execute()) {
        markProcessed($linknet, $id);
    }
    $stmt->close();
}

// Função para obter qualidades necessárias
function getQualidadesNecessarias($link, $nprodid) {
    $sql = "SELECT segunda, maxsegunda FROM tblmalotesnprod WHERE Nprod = ? AND Estado = 1";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $nprodid);
    $stmt->execute();
    $stmt->bind_result($segunda, $maxsegunda);
    $stmt->fetch();
    $stmt->close();
    
    return ['segunda' => $segunda, 'maxsegunda' => $maxsegunda];
}

// Função para contar malotes por qualidade
function countMalotesPorQualidade($link, $medida_part, $cargaid, $qualidade) {
    $sql = "SELECT COUNT(*) 
            FROM tblmalotes 
            WHERE medida_part = ?
            AND Carga = ?
            AND Part_qual = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("sii", $medida_part, $cargaid, $qualidade);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    
    return $count;
}

// Função para contar todos os malotes de uma medida na carga
function countMalotesCarga($link, $medida_part, $cargaid) {
    $sql = "SELECT COUNT(*) 
            FROM tblmalotes 
            WHERE medida_part = ?
            AND Carga = ?
            AND Estado != 0"; // Exclui cancelados
    $stmt = $link->prepare($sql);
    $stmt->bind_param("si", $medida_part, $cargaid);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    
    return $count;
}

// Função para contar o total de malotes já inseridos na carga (todas as medidas)
function countMalotesCargaTotal($link, $cargaid) {
    $sql = "SELECT COUNT(*) 
            FROM tblmalotes 
            WHERE Carga = ?
            AND Estado != 0"; // Exclui cancelados
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $cargaid);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    
    return $count;
}

// Função para obter o total de malotes que a carga precisa (soma do Qty de todas as medidas da NPROD)
function getTotalQtyCarga($link, $nprodid) {
    $sql = "SELECT SUM(Qty) 
            FROM tblmalotesnprod 
            WHERE Nprod = ?
            AND Estado = 1";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $nprodid);
    $stmt->execute();
    $stmt->bind_result($total);
    $stmt->fetch();
    $stmt->close();
    
    return $total;
}

// Função para verificar se todas as medidas estão completas
function checkAllMeasurementsComplete($link, $nprodid, $cargaid) {
    $sql = "SELECT COUNT(*) as incompletas 
            FROM tblmalotesnprod 
            WHERE Nprod = ? 
            AND (completa = 0 OR completa IS NULL)
            AND Estado = 1";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $nprodid);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return ($data['incompletas'] == 0);
}

// Função para encontrar nota de produção correspondente
function findNprod($link, $medida_part) {
    $nprod_sql = "SELECT npm.Nprod, npm.Qty, npm.medida_part, np.Estado, np.planeada,
                         npm.segunda, npm.maxsegunda, np.HT, npm.trav_qual
                    FROM tblnprod np
                    JOIN tblmalotesnprod npm ON np.NprodID = npm.Nprod
                    LEFT JOIN tblcargas c ON np.NprodID = c.Nprod AND c.Estado = 2
                    WHERE (np.Estado = 2 OR np.Estado = 1) 
                    AND np.NumNprod IS NOT NULL 
                    AND np.NumNprod != 0
                    AND npm.medida_part = ?
                    AND npm.Estado = 1 
                    AND (npm.completa = 0 OR npm.completa IS NULL)
                    ORDER BY 
                        CASE 
                            WHEN np.Estado = 2 THEN 1 
                            ELSE 2 
                        END ASC,
                        CASE 
                            WHEN np.Estado = 2 THEN COALESCE(c.Ordem, 999999)
                            ELSE COALESCE(np.Ordem, 999999)
                        END ASC,
                        np.Nprod ASC
                    LIMIT 1";
    
    $stmt = $link->prepare($nprod_sql);
    $stmt->bind_param("s", $medida_part);
    $stmt->execute();
    $result = $stmt->get_result();
    $nprod = $result->fetch_assoc();
    $stmt->close();
    
    return $nprod;
}

// Função para obter carga associada
function getCarga($link, $nprodid) {
    $sql = "SELECT CargasID FROM tblcargas WHERE Nprod = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $nprodid);
    $stmt->execute();
    $stmt->bind_result($cargaid);
    $stmt->fetch();
    $stmt->close();
    
    return $cargaid;
}

// Função para obter o código/referência da carga (ex: "CRG2026/593"), usado nas mensagens WhatsApp
// TODO Paulo: confirmar o nome real da coluna em tblcargas (assumi "CodigoCarga")
function getCodigoCarga($link, $cargaid) {
    $sql = "SELECT Carga FROM tblcargas WHERE CargasID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $cargaid);
    $stmt->execute();
    $stmt->bind_result($codigo);
    $stmt->fetch();
    $stmt->close();

    return $codigo;
}

// Função para atualizar estado da nota de produção
function updateNprodEstado($link, $nprodid, $estado) {
    $sql = "UPDATE tblnprod SET Estado = ? WHERE NprodID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("ii", $estado, $nprodid);
    $stmt->execute();
    $stmt->close();
}

// Função para converter timestamp ISO UTC (origem) para 'Y-m-d H:i:s' em Europe/Lisbon
function converterCreatedAt($createdAtOrigem) {
    if (empty($createdAtOrigem)) {
        error_log("converterCreatedAt: valor vazio/nulo na origem, a usar hora atual como fallback");
        return date('Y-m-d H:i:s.v');
    }
    try {
        $dt = new DateTime($createdAtOrigem, new DateTimeZone('UTC'));
        $dt->setTimezone(new DateTimeZone('Europe/Lisbon'));
        return $dt->format('Y-m-d H:i:s.v');
    } catch (Exception $e) {
        error_log("converterCreatedAt: erro ao converter '{$createdAtOrigem}': " . $e->getMessage());
        return date('Y-m-d H:i:s.v'); // fallback: hora atual, para não rebentar o insert
    }
}

// Função para inserir malote
function insertMalote($link, $row, $id, $sizeStrings, $estado_malote, $createdAt, $nprodid = null, $cargaid = null) {
    // Base SQL with common fields
    $insert_sql = "INSERT INTO tblmalotes 
                  (Part_qual, Part_num, Part_length, Part_width, Part_thick,
                   Trav_qual, Trav_num, Trav_length, Trav_width, Trav_thick,
                   MaloteIDNet, 
                   Partsize, Travsize, 
                   Partsize_original, Travsize_original,
                   Mal_Partsize, Mal_Travsize, 
                   medida_part, medida_trav, site, linha, Estado, 
                   created_by, created_at";

    // Conditionally add Nprod and Carga fields if provided
    if ($nprodid !== null && $cargaid !== null) {
        $insert_sql .= ", Nprod, Carga";
    }

    // Base values part — created_at agora é '?', não NOW()
    $insert_sql .= ") VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Import', ?";

    // Conditionally add Nprod and Carga values if provided
    if ($nprodid !== null && $cargaid !== null) {
        $insert_sql .= ", ?, ?";
    }

    $insert_sql .= ")";

    $stmt = $link->prepare($insert_sql);
    
    if ($nprodid !== null && $cargaid !== null) {
        // Bind parameters when Nprod and Carga are provided
        $stmt->bind_param(
            "iiiiiiiiiisssssssssiiisii", 
            $row['part_qual'], 
            $row['part_num'], 
            $row['part_length'], 
            $row['part_width'], 
            $row['part_thick'],
            $row['trav_qual'], 
            $row['trav_num'], 
            $row['trav_length'], 
            $row['trav_width'], 
            $row['trav_thick'],
            $id, 
            $sizeStrings['partsize'], 
            $sizeStrings['travsize'], 
            $sizeStrings['partsize'], 
            $sizeStrings['travsize'],
            $sizeStrings['mal_partsize'], 
            $sizeStrings['mal_travsize'],
            $sizeStrings['medida_part'], 
            $sizeStrings['medida_trav'], 
            $row['fabrica'], 
            $row['linha'], 
            $estado_malote,
            $createdAt,
            $nprodid, 
            $cargaid
        );
    } else {
        // Bind parameters without Nprod and Carga
        $stmt->bind_param(
            "iiiiiiiiiisssssssssiiis", 
            $row['part_qual'], 
            $row['part_num'], 
            $row['part_length'], 
            $row['part_width'], 
            $row['part_thick'],
            $row['trav_qual'], 
            $row['trav_num'], 
            $row['trav_length'], 
            $row['trav_width'], 
            $row['trav_thick'],
            $id, 
            $sizeStrings['partsize'], 
            $sizeStrings['travsize'],
            $sizeStrings['partsize'], 
            $sizeStrings['travsize'], 
            $sizeStrings['mal_partsize'], 
            $sizeStrings['mal_travsize'],
            $sizeStrings['medida_part'], 
            $sizeStrings['medida_trav'], 
            $row['fabrica'], 
            $row['linha'], 
            $estado_malote,
            $createdAt
        );
    }
    
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

// Função para atualizar o estado da carga
function updateCargaEstado($link, $cargaid, $estado) {
    $sql = "UPDATE tblcargas SET Estado = ? WHERE CargasID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("ii", $estado, $cargaid);
    $stmt->execute();
    $stmt->close();
}

function markProcessed($linknet, $id) {
    $sql = "UPDATE tblmalotes SET processado = 1 WHERE maloteid = ?";
    $stmt = $linknet->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
}

// Função para verificar se um malote deve ser aceito na carga
function deveAceitarMalote($link, $nprodid, $part_qual, $medida_part, $cargaid) {
    // Busca dados da NPROD
    $sql = "SELECT Qty, segunda, maxsegunda FROM tblmalotesnprod WHERE Nprod = ? AND medida_part = ? AND Estado = 1";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("is", $nprodid, $medida_part);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();

    if (!$data) return false;

    // Se for qualidade 1, sempre aceita (até completar Qty)
    if ($part_qual == 1) {
        return true;
    }

    // Se for qualidade 2, verifica se a NPROD aceita e se não ultrapassou maxsegunda
    if ($part_qual == 2 && $data['segunda'] == 1) {
        $total_segunda = countMalotesPorQualidade($link, $medida_part, $cargaid, 2);
        
        if ($data['maxsegunda'] == 0) {
            return true; // Aceita sem limite
        }
        
        return ($total_segunda < $data['maxsegunda']);
    }

    return false;
}

function markMedidaCompleta($link, $nprodid, $medida_part, $completa) {
    $sql = "UPDATE tblmalotesnprod 
            SET completa = ? 
            WHERE Nprod = ? 
            AND medida_part = ?
            AND Estado = 1";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("iis", $completa, $nprodid, $medida_part);
    $success = $stmt->execute();
    $stmt->close();
    
    return $success;
}

function completaNextValue($link, $nprodid) {
    $sql = "SELECT MAX(completa) + 1 as proximo_valor 
            FROM tblmalotesnprod 
            WHERE Nprod = ? 
            AND Estado = 1";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $nprodid);
    $stmt->execute();
    $stmt->bind_result($proximo_valor);
    $stmt->fetch();
    $stmt->close();
    
    return $proximo_valor;
}

try {
    // Selecionar registros não processados da tabela de origem
    $sql = "SELECT * FROM tblmalotes WHERE processado IS NULL";
    $result = $linknet->query($sql);

    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $id = $row['maloteid'];
            $estado = $row['estado'];
            
            // Construir strings de tamanho
            $sizeStrings = buildSizeStrings($row);

            // Converter created_at da origem (UTC ISO) para Europe/Lisbon
            $createdAt = converterCreatedAt($row['created_at']);

            // Converter a linha de produção do sistema externo para o seu sistema
            $linhaConvertida = converterLinhaProducao($row['fabrica'], $row['linha']);
            $row['linha'] = $linhaConvertida;

            // Processar conforme o estado
            if ($estado == -1) {
                $horaCriacaoOrigem = substr($row['created_at'], 11, 8);

                if ($horaCriacaoOrigem < '20:59:00' || $horaCriacaoOrigem > '21:01:00') {
                    // Cancelamento genuíno, fora da janela do reset diário
                    $sizeStrings = buildSizeStrings($row);
                    processCancelamento($link, $linknet, $id, $sizeStrings['partsize'], $sizeStrings['travsize']);
                } else {
                    // Dentro da janela 20:59–21:01 — reset diário do Firebase no servidor de origem.
                    // Ignora a ação de cancelamento, mas marca como processado para não reaparecer.
                    markProcessed($linknet, $id);
                    error_log("Cancelamento ignorado (janela de reset diário) para malote id={$id}, hora origem={$horaCriacaoOrigem}");
                }
                continue;
            } 
            
            if ($estado == 1) {
                // Procurar nota de produção correspondente
                $nprod = findNprod($link, $sizeStrings['medida_part']);
                
                if ($nprod) {
                    $nprodid = $nprod['Nprod'];
                    $cargaid = getCarga($link, $nprodid);
                    
                    // VERIFICAÇÃO DA QUALIDADE DOS TRAVAMENTOS
                    // Se a NPROD tem trav_qual = 2, ajusta o malote
                    if (isset($nprod['trav_qual']) && $nprod['trav_qual'] == 2) {
                        ajustarQualidadeTravamentos($row, $nprod['trav_qual']);
                        
                        // Reconstruir as strings de tamanho após ajuste
                        $sizeStrings = buildSizeStrings($row);
                    }
                    
                    // Verificar se pode aceitar o malote
                    $aceitar_malote = deveAceitarMalote(
                        $link, 
                        $nprodid, 
                        $row['part_qual'], 
                        $sizeStrings['medida_part'], 
                        $cargaid
                    );

                    // Verificar se precisa mudar estado para produção (2)
                    if ($nprod['Estado'] == 1 && $nprod['planeada'] == 1 && $aceitar_malote) {
                        updateNprodEstado($link, $nprodid, 2);
                        updateCargaEstado($link, $cargaid, 2);
                    }

                    // Inserir malote se for aceite
                    if ($aceitar_malote) {
                        $estado_malote = $nprod['HT'] == 1 ? 3 : 7;
                        if (insertMalote($link, $row, $id, $sizeStrings, $estado_malote, $createdAt, $nprodid, $cargaid)) {
                            markProcessed($linknet, $id);
                            
                            $total_carga = countMalotesCarga($link, $sizeStrings['medida_part'], $cargaid);

                            // Avisa quando faltarem exatamente 5 malotes para completar o TOTAL da carga
                            // (soma de todas as medidas da NPROD, não apenas esta medida)
                            $totalInseridoCarga = countMalotesCargaTotal($link, $cargaid);
                            $totalQtyCarga = getTotalQtyCarga($link, $nprodid);
                            if (($totalQtyCarga - $totalInseridoCarga) == 5) {
                                $codigoCarga = getCodigoCarga($link, $cargaid);
                                enviarMensagemWhatsApp("Faltam 5 malotes para terminar a Carga {$codigoCarga}.");
                            }

                            if ($total_carga >= $nprod['Qty']) {
                                $proximo_valor = completaNextValue($link, $nprodid);
                                
                                // Marca a medida como completa com o valor sequencial
                                if (markMedidaCompleta($link, $nprodid, $sizeStrings['medida_part'], $proximo_valor)) {
                                    // Verifica se todas as medidas desta NPROD estão completas
                                    if (checkAllMeasurementsComplete($link, $nprodid, $cargaid)) {
                                        // Atualiza estado da NPROD para 3 (completa)
                                        updateNprodEstado($link, $nprodid, 3);
                                        
                                        // Define o estado da carga (3 para HT, 7 para normal)
                                        $estado_carga = $nprod['HT'] == 1 ? 3 : 7;
                                        updateCargaEstado($link, $cargaid, $estado_carga);

                                        // Avisa que a carga ficou concluída
                                        $codigoCarga = getCodigoCarga($link, $cargaid);
                                        enviarMensagemWhatsApp("Carga {$codigoCarga} concluída.");
                                    }
                                }
                            }
                        }
                    } else {
                        // Inserir sem associação a NPROD/Carga
                        if (insertMalote($link, $row, $id, $sizeStrings, 3, $createdAt)) {
                            markProcessed($linknet, $id);
                        }
                    }
                } else {
                    // Quando não encontra NPROD, insere o malote sem carga/NPROD
                    if (insertMalote($link, $row, $id, $sizeStrings, 3, $createdAt)) {
                        markProcessed($linknet, $id);
                    }
                }
            }
        }
    }
} catch (Exception $e) {
    error_log("Erro: " . $e->getMessage());
    echo "Erro: " . $e->getMessage();
} finally {
    $linknet->close();
    $link->close();
}
?>