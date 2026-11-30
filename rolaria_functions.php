<?php
function importarNovosDados($link, $linknet, $username = null) {
    $username = $username ?? ($_SESSION['username'] ?? 'Sistema');

    $importados = 0;
    $erros = [];
    $fornecedores_criados = 0;
    $fornecedores_existentes = 0;

    try {
        if (!$link || !$linknet) {
            throw new Exception("Conexão com o banco de dados falhou");
        }

        $sql = "SELECT 
                    ID, Talao_doc, Data_doc, CodForn_doc, NomeForn_Doc,
                    DescProd_doc, Cert_doc, Guia_doc, Peso_doc, Processado
                FROM rolaria 
                WHERE (Processado IS NULL OR Processado = 0)
                ORDER BY Talao_doc ASC";

        $result = $linknet->query($sql);
        if (!$result) {
            throw new Exception("Erro na consulta: " . $linknet->error);
        }

        $total_encontrados = $result->num_rows;

        while ($row = $result->fetch_assoc()) {
            $num_talao   = !empty($row['Talao_doc']) ? intval($row['Talao_doc']) : null;
            $data        = !empty($row['Data_doc'])  ? date('Y-m-d', strtotime($row['Data_doc'])) : null;
            $tonelada_kg = !empty($row['Peso_doc'])  ? floatval($row['Peso_doc']) : null;
            $cod_forn    = !empty($row['CodForn_doc']) ? trim($row['CodForn_doc']) : null;
            $nome_forn   = !empty($row['NomeForn_Doc']) ? trim($row['NomeForn_Doc']) : $cod_forn;

            $tipo_certificacao   = mapearCertificacao($row['Cert_doc']);
            $cert_texto_original = !empty($row['Cert_doc']) ? $row['Cert_doc'] : '';

            // Verificar se o talão já existe
            $check_stmt = $link->prepare("SELECT ID FROM tblrolaria WHERE Num_Talao = ?");
            $check_stmt->bind_param("i", $num_talao);
            $check_stmt->execute();
            $ja_existe = $check_stmt->get_result()->num_rows > 0;
            $check_stmt->close();

            if ($ja_existe) {
                $upd = $linknet->prepare("UPDATE rolaria SET Processado = 1 WHERE ID = ?");
                $upd->bind_param("i", $row['ID']);
                $upd->execute();
                $upd->close();
                continue;
            }

            $link->begin_transaction();
            $linknet->begin_transaction();

            try {
                // ==========================================================
                // GERENCIAMENTO DE FORNECEDORES
                // ==========================================================

                $fornecedorID = null;

                if (!empty($cod_forn)) {

                    // Procurar pelo código importado
                    $stmt = $link->prepare("
                        SELECT FornecedorID
                        FROM tblfornecedores_codigos
                        WHERE Sistema='Rolaria'
                        AND CodigoExterno=?
                        LIMIT 1
                    ");

                    $stmt->bind_param("s", $cod_forn);
                    $stmt->execute();

                    $res = $stmt->get_result();

                    if ($rowF = $res->fetch_assoc()) {

                        // fornecedor já existe
                        $fornecedorID = $rowF['FornecedorID'];
                        $fornecedores_existentes++;

                    } else {

                        //-----------------------------------------------------
                        // Criar fornecedor
                        //-----------------------------------------------------

                        // gerar código interno F0001
                        $codigo = "F" . str_pad(
                            (int)$link->query("SELECT IFNULL(MAX(FornecedorID),0)+1 AS id FROM tblfornecedores")
                                ->fetch_assoc()['id'],
                            4,
                            "0",
                            STR_PAD_LEFT
                        );

                        $insert = $link->prepare("
                            INSERT INTO tblfornecedores
                            (
                                Codigo,
                                Nome
                            )
                            VALUES
                            (
                                ?,
                                ?
                            )
                        ");

                        $insert->bind_param(
                            "ss",
                            $codigo,
                            $nome_forn
                        );

                        if (!$insert->execute()) {
                            throw new Exception($insert->error);
                        }

                        $fornecedorID = $insert->insert_id;

                        //-----------------------------------------------------
                        // Criar mapeamento
                        //-----------------------------------------------------

                        $map = $link->prepare("
                            INSERT INTO tblfornecedores_codigos
                            (
                                FornecedorID,
                                Sistema,
                                CodigoExterno
                            )
                            VALUES
                            (
                                ?,
                                'Rolaria',
                                ?
                            )
                        ");

                        $map->bind_param(
                            "is",
                            $fornecedorID,
                            $cod_forn
                        );

                        if (!$map->execute()) {
                            throw new Exception($map->error);
                        }

                        $fornecedores_criados++;

                    }

                    $stmt->close();
                }

                // === INSERÇÃO NA TBLROLARIA ===
                $insert_stmt = $link->prepare("INSERT INTO tblrolaria (
                    Num_Talao, Data, Cod_Forn, Fornecedores, FornecedorID,
                    Produto, Certificacao, Tipo_Certificacao, Tonelada, 
                    Guia, Estado, Created_by, Created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, NOW(3))");

                $insert_stmt->bind_param(
                    "isssissssss",
                    $num_talao, 
                    $data, 
                    $cod_forn, 
                    $nome_forn,
                    $fornecedorID,
                    $row['DescProd_doc'], 
                    $cert_texto_original, 
                    $tipo_certificacao,
                    $tonelada_kg, 
                    $row['Guia_doc'], 
                    $username
                );

                if (!$insert_stmt->execute()) {
                    throw new Exception("Erro ao inserir Talão {$num_talao}: " . $insert_stmt->error);
                }
                $insert_stmt->close();

                // Marcar como processado na origem
                $upd = $linknet->prepare("UPDATE rolaria SET Processado = 1, Processado_em = NOW() WHERE ID = ?");
                $upd->bind_param("i", $row['ID']);
                if (!$upd->execute()) {
                    throw new Exception("Erro ao marcar Talão {$num_talao} como processado: " . $upd->error);
                }
                $upd->close();

                $link->commit();
                $linknet->commit();
                $importados++;

            } catch (Exception $e) {
                $link->rollback();
                $linknet->rollback();
                $erros[] = $e->getMessage();
                error_log("ERRO no talão {$num_talao}: " . $e->getMessage());
            }
        }

        // Retornar com informações adicionais
        return [
            'success' => true, 
            'importados' => $importados, 
            'erros' => $erros, 
            'total_encontrados' => $total_encontrados,
            'fornecedores_criados' => $fornecedores_criados,
            'fornecedores_existentes' => $fornecedores_existentes,
            'mensagem' => "Importação concluída. {$importados} registros importados. " .
                          "{$fornecedores_criados} fornecedores criados. " .
                          "{$fornecedores_existentes} fornecedores existentes utilizados."
        ];

    } catch (Exception $e) {
        error_log("ERRO GERAL na importação: " . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage(), 'importados' => 0];
    }
}

function mapearCertificacao($cert_doc) {
    if (empty($cert_doc)) {
        return 'NENHUM';
    }
    
    $cert = strtoupper(trim($cert_doc));
    
    if (strpos($cert, 'FSC') !== false && strpos($cert, 'PEFC') !== false) {
        return 'AMBOS';
    } elseif (strpos($cert, 'FSC') !== false) {
        return 'FSC';
    } elseif (strpos($cert, 'PEFC') !== false) {
        return 'PEFC';
    }
    
    return 'NENHUM';
}

function getFatorConversao($link, $data) {
    $sql = "SELECT *
            FROM tblconversao
            WHERE DataInicio <= ?
            ORDER BY DataInicio DESC
            LIMIT 1";

    $stmt = $link->prepare($sql);
    $stmt->bind_param("s", $data);
    $stmt->execute();
    $result = $stmt->get_result();

    return $result->fetch_assoc();
}

function criarCredito($link, $rolariaID, $tipoCertificacao, $data, $toneladas, $alegacao, $produtoID = null) {
    
    // Se não for FSC/PEFC (tipo_certificacao = 1), não cria crédito
    if ($tipoCertificacao == 1) {
        error_log("Rolaria ID {$rolariaID}: tipo_certificacao=1 (Não Certificada) - Não gerando créditos");
        return false;
    }
    
    // Só gera crédito se a espécie do registo estiver definida em tblespecies com contasCredito = 1.
    // (não filtra por canceled_at: desativar uma espécie só a tira do dropdown, não muda a regra)
    $esp = $link->prepare("SELECT e.contasCredito
                           FROM tblrolaria r
                           LEFT JOIN tblespecies e ON e.especie = r.Especie
                           WHERE r.ID = ?");
    $esp->bind_param("i", $rolariaID);
    $esp->execute();
    $rowEsp = $esp->get_result()->fetch_assoc();
    $esp->close();
    if (!$rowEsp || $rowEsp['contasCredito'] === null || (int)$rowEsp['contasCredito'] !== 1) {
        error_log("Rolaria ID {$rolariaID}: espécie vazia, desconhecida ou sem contasCredito - Não gerando créditos");
        return false;
    }

    // Verificar se já existe crédito para esta rolaria
    $check = $link->prepare("SELECT CreditoID FROM tblcreditos WHERE RolariaID = ?");
    $check->bind_param("i", $rolariaID);
    $check->execute();
    
    if ($check->get_result()->num_rows > 0) {
        error_log("Rolaria ID {$rolariaID}: Crédito já existe, não será recriado");
        return false; // já existe crédito
    }
    
    // Buscar fator de conversão
    $fator = getFatorConversao($link, $data);
    if (!$fator) {
        error_log("Rolaria ID {$rolariaID}: Fator de conversão não encontrado para data {$data}");
        return false;
    }
    
    // Calcular volumes totais em m³ (baseado nas toneladas)
    $madeira_total_m3 = $toneladas / 1000 * $fator['Madeira'];
    $serrim_total_m3 = $toneladas / 1000 * $fator['Serrim'];
    $estilha_total_m3 = $toneladas / 1000 * $fator['Estilha'];
    $casca_total_m3 = $toneladas / 1000 * $fator['Casca'];
    
    // Calcular volumes certificados e controlados baseado na alegação
    $percentualCert = $alegacao / 100;
    $percentualCont = 1 - $percentualCert;
    
    $madeira_cert_m3 = $madeira_total_m3 * $percentualCert;
    $serrim_cert_m3 = $serrim_total_m3 * $percentualCert;
    $estilha_cert_m3 = $estilha_total_m3 * $percentualCert;
    $casca_cert_m3 = $casca_total_m3 * $percentualCert;
    
    $madeira_cont_m3 = $madeira_total_m3 * $percentualCont;
    $serrim_cont_m3 = $serrim_total_m3 * $percentualCont;
    $estilha_cont_m3 = $estilha_total_m3 * $percentualCont;
    $casca_cont_m3 = $casca_total_m3 * $percentualCont;
    
    // Validade = +2 anos
    $data_validade = date('Y-m-d', strtotime($data . ' +2 years'));
    
    error_log("=== CRIANDO CRÉDITO PARA ROLARIA ID {$rolariaID} ===");
    error_log("Tipo Certificação: {$tipoCertificacao} | Alegação: {$alegacao}%");
    error_log("Toneladas: {$toneladas} | Fator Madeira: {$fator['Madeira']}");
    error_log("Madeira Cert: " . number_format($madeira_cert_m3, 3) . " m³ | Madeira Cont: " . number_format($madeira_cont_m3, 3) . " m³");
    error_log("Serrim Cert: " . number_format($serrim_cert_m3, 3) . " m³ | Serrim Cont: " . number_format($serrim_cont_m3, 3) . " m³");
    error_log("Estilha Cert: " . number_format($estilha_cert_m3, 3) . " m³ | Estilha Cont: " . number_format($estilha_cont_m3, 3) . " m³");
    error_log("Casca Cert: " . number_format($casca_cert_m3, 3) . " m³ | Casca Cont: " . number_format($casca_cont_m3, 3) . " m³");
    
    // Inserir crédito
    $sql = "INSERT INTO tblcreditos 
            (RolariaID, CertID,
            MadeiraCertTotal, SerrimCertTotal, EstilhaCertTotal, CascaCertTotal,
            MadeiraContTotal, SerrimContTotal, EstilhaContTotal, CascaContTotal,
            MadeiraCertDisponivel, SerrimCertDisponivel, EstilhaCertDisponivel, CascaCertDisponivel,
            MadeiraContDisponivel, SerrimContDisponivel, EstilhaContDisponivel, CascaContDisponivel,
            DataCriacao, DataValidade)
            VALUES (?, ?, 
            ?, ?, ?, ?,
            ?, ?, ?, ?,
            ?, ?, ?, ?,
            ?, ?, ?, ?,
            ?, ?)";
    
    $stmt = $link->prepare($sql);
    $stmt->bind_param(
        "iiddddddddddddddddss",
        $rolariaID,
        $tipoCertificacao,
        $madeira_cert_m3,
        $serrim_cert_m3,
        $estilha_cert_m3,
        $casca_cert_m3,
        $madeira_cont_m3,
        $serrim_cont_m3,
        $estilha_cont_m3,
        $casca_cont_m3,
        $madeira_cert_m3,
        $serrim_cert_m3,
        $estilha_cert_m3,
        $casca_cert_m3,
        $madeira_cont_m3,
        $serrim_cont_m3,
        $estilha_cont_m3,
        $casca_cont_m3,
        $data,
        $data_validade
    );
    
    if (!$stmt->execute()) {
        error_log("ERRO ao inserir crédito: " . $stmt->error);
        return false;
    }
    
    $creditoID = $stmt->insert_id;
    
    // Registrar movimentos de entrada para cada tipo de material
    registrarMovimentoEntrada($link, $creditoID, $tipoCertificacao, $madeira_cert_m3, $serrim_cert_m3, $estilha_cert_m3, $casca_cert_m3, $madeira_cont_m3, $serrim_cont_m3, $estilha_cont_m3, $casca_cont_m3, $rolariaID);
    
    error_log("Crédito criado com sucesso! CreditoID: {$creditoID}");
    return true;
}
function registrarMovimentoEntrada($link, $creditoID, $tipoCertificacao, $madeira_cert, $serrim_cert, $estilha_cert, $casca_cert, $madeira_cont, $serrim_cont, $estilha_cont, $casca_cont, $rolariaID) {
    
    $mov = $link->prepare("INSERT INTO tblmovimentos_credito 
        (CreditoID, Tipo, Certificacao,
        MadeiraCert, SerrimCert, EstilhaCert, CascaCert,
        MadeiraCont, SerrimCont, EstilhaCont, CascaCont,
        DocumentoRef, DataMovimento)
        VALUES (?, 'ENTRADA', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    
    $ref = "Rolaria ID: " . $rolariaID;
    
    $mov->bind_param("iidddddddds", 
        $creditoID, 
        $tipoCertificacao,
        $madeira_cert, 
        $serrim_cert, 
        $estilha_cert, 
        $casca_cert,
        $madeira_cont, 
        $serrim_cont, 
        $estilha_cont, 
        $casca_cont,
        $ref
    );
    
    if (!$mov->execute()) {
        error_log("ERRO ao registrar movimento de entrada: " . $mov->error);
    } else {
        error_log("Movimento de entrada registrado para CreditoID: {$creditoID}");
    }
}