<?php
// Garantir que a sessão está iniciada
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ============================================
// USAR A VARIÁVEL ISOLADA EM VEZ DA GLOBAL
// ============================================
// A variável $nprodid_isolated é definida no editarcarga.php antes do include
// Se não existir, tentar buscar da sessão
if (!isset($nprodid_isolated) || $nprodid_isolated == 0) {
    $nprodid_isolated = $_SESSION['nprodid_current'] ?? 0;
}

// SÓ PROCESSAR SE FOR UM POST ESPECÍFICO DESTE INCLUDE
$is_editnprod_action = isset($_POST['add_malote_nprod']) || 
                       isset($_POST['update_malote_nprod']) || 
                       isset($_POST['remove_malote_nprod']);

// ============================================
// PROCESSAR UTILIZAÇÃO DE MALOTES EM STOCK
// ============================================
if (isset($_POST['use_stock_malotes'])) {

    function recalcularStringsMalote($part_num, $part_length, $part_width, $part_thick, $part_qual,
                                      $trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual) {
        
        if ($trav_num == 0) {
            $trav_qual = $trav_num = $trav_length = $trav_width = $trav_thick = null;
        }
        
        if ($part_qual == 1) {
            $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick}";
        } else {
            $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
        }
        
        if ($trav_qual == 1) {
            $travsize = ($trav_num > 0) ? "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick}" : "";
        } else {
            $travsize = ($trav_num > 0) ? "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª" : "";
        }
        
        $mal_partsize = "{$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
        $mal_travsize = ($trav_num > 0) ? "{$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª" : "";
        $medida_part = "{$part_length}X{$part_width}X{$part_thick}";
        $medida_trav = ($trav_num > 0) ? "{$trav_length}X{$trav_width}X{$trav_thick}" : "";
        
        return [
            'partsize' => $partsize,
            'travsize' => $travsize,
            'mal_partsize' => $mal_partsize,
            'mal_travsize' => $mal_travsize,
            'medida_part' => $medida_part,
            'medida_trav' => $medida_trav
        ];
    }

    error_log("=== USE_STOCK_MALOTES PROCESSANDO (editnprodcarga) ===");
    error_log(print_r($_POST, true));
    
    $nprod_id = isset($_POST['nprod_id']) ? intval($_POST['nprod_id']) : 0;
    $cargaid = isset($_POST['cargaid']) ? intval($_POST['cargaid']) : 0;
    $medida_part = isset($_POST['medida_part']) ? $_POST['medida_part'] : '';
    $opcao = isset($_POST['opcao']) ? $_POST['opcao'] : 'ambos';
    $quantidade = isset($_POST['quantidade']) ? intval($_POST['quantidade']) : 20;
    $segunda = isset($_POST['segunda']) ? intval($_POST['segunda']) : 0;
    $maxsegunda = isset($_POST['maxsegunda']) ? intval($_POST['maxsegunda']) : 0;
    $peso = isset($_POST['peso']) ? intval($_POST['peso']) : 0;
    $cubico = isset($_POST['cubico']) ? floatval($_POST['cubico']) : 0;
    $completa = isset($_POST['completa']) ? intval($_POST['completa']) : 0;
    $part_num = isset($_POST['part_num']) ? intval($_POST['part_num']) : 1;
    $part_length = isset($_POST['part_length']) ? intval($_POST['part_length']) : 0;
    $part_width = isset($_POST['part_width']) ? intval($_POST['part_width']) : 0;
    $part_thick = isset($_POST['part_thick']) ? intval($_POST['part_thick']) : 0;
    $part_qual = isset($_POST['part_qual']) ? intval($_POST['part_qual']) : 1;
    $trav_num = isset($_POST['trav_num']) ? intval($_POST['trav_num']) : 0;
    $trav_length = isset($_POST['trav_length']) ? intval($_POST['trav_length']) : 0;
    $trav_width = isset($_POST['trav_width']) ? intval($_POST['trav_width']) : 0;
    $trav_thick = isset($_POST['trav_thick']) ? intval($_POST['trav_thick']) : 0;
    $trav_qual = isset($_POST['trav_qual']) ? intval($_POST['trav_qual']) : 0;
    $strings = isset($_POST['strings']) ? json_decode($_POST['strings'], true) : [];
    
    error_log("Dados: nprod_id=$nprod_id, cargaid=$cargaid, medida_part=$medida_part, opcao=$opcao");
    
    if ($nprod_id == 0 || empty($medida_part)) {
        $msg = "Dados incompletos para processar a solicitação.";
        error_log("ERRO: $msg");
        echo "<script>alert('$msg'); window.location.href = '" . $_SERVER['PHP_SELF'] . "?nprod=$nprod_id';</script>";
        exit;
    }
    
    // Buscar carga se não foi fornecida
    if ($cargaid == 0) {
        $sql_busca = "SELECT CargasID FROM tblcargas WHERE Nprod = ?";
        $stmt_busca = $link->prepare($sql_busca);
        $stmt_busca->bind_param("i", $nprod_id);
        $stmt_busca->execute();
        $result_busca = $stmt_busca->get_result();
        if ($row_busca = $result_busca->fetch_assoc()) {
            $cargaid = $row_busca['CargasID'];
            error_log("Carga encontrada via busca: $cargaid");
        }
        $stmt_busca->close();
    }
    
    if ($cargaid == 0) {
        $msg = "Erro: Não foi encontrada uma carga associada a esta Nota de Produção!";
        error_log("ERRO: $msg");
        echo "<script>alert('$msg'); window.location.href = '" . $_SERVER['PHP_SELF'] . "?nprod=$nprod_id';</script>";
        exit;
    }
    
    $link->begin_transaction();
    
    try {
        // Recalcular strings
        $strings = recalcularStringsMalote(
            $part_num, $part_length, $part_width, $part_thick, $part_qual,
            $trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual
        );
        
        // Adicionar à Nprod
        $username = isset($_SESSION['username']) ? $_SESSION['username'] : 'System';
        $currentTime = date('Y-m-d H:i:s');
        
        $sql_insert = "INSERT INTO tblmalotesnprod (
                        Nprod, Qty, segunda, maxsegunda, peso, cubico, completa,
                        Part_num, Part_length, Part_width, Part_thick, Part_qual,
                        Trav_num, Trav_length, Trav_width, Trav_thick, Trav_qual,
                        Partsize, Travsize, Mal_Partsize, Mal_Travsize, medida_part, medida_trav,
                        Estado, created_by, created_at, edited_by, edited_at
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?, ?,
                        1, ?, ?, ?, ?
                    )";
        
        $stmt_insert = $link->prepare($sql_insert);
        if (!$stmt_insert) {
            throw new Exception("Erro na preparação do INSERT: " . $link->error);
        }
        
        $stmt_insert->bind_param("iiiiidiiiiiiiiiiissssssssss", 
            $nprod_id, $quantidade, $segunda, $maxsegunda, $peso, $cubico, $completa,
            $part_num, $part_length, $part_width, $part_thick, $part_qual,
            $trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual,
            $strings['partsize'], $strings['travsize'],
            $strings['mal_partsize'], $strings['mal_travsize'],
            $strings['medida_part'], $strings['medida_trav'],
            $username, $currentTime, $username, $currentTime);
        
        if (!$stmt_insert->execute()) {
            throw new Exception("Erro ao inserir malote: " . $stmt_insert->error);
        }
        $stmt_insert->close();
        
        error_log("Medida inserida na Nota de Produção com sucesso!");
        
        $malotes_usados = 0;
        $malotes_ignorados = 0;
        
        // Se opção for diferente de 'nenhum', adicionar malotes à carga
        if ($opcao != 'nenhum') {
            $sql_stock = "SELECT MaloteID, Part_qual, Estado, Passaporte FROM tblmalotes 
                          WHERE Carga IS NULL 
                          AND medida_part = ? 
                          AND Estado IN (3, 4, 5, 6, 7)";
            $stmt_stock = $link->prepare($sql_stock);
            $stmt_stock->bind_param("s", $medida_part);
            $stmt_stock->execute();
            $result_stock = $stmt_stock->get_result();
            
            $total_stock = $result_stock->num_rows;
            error_log("Malotes em stock encontrados: $total_stock");
            
            if ($total_stock > 0) {
                // Buscar estado da carga
                $sql_carga = "SELECT Estado, HT FROM tblcargas WHERE CargasID = ?";
                $stmt_carga = $link->prepare($sql_carga);
                $stmt_carga->bind_param("i", $cargaid);
                $stmt_carga->execute();
                $result_carga = $stmt_carga->get_result();
                $row_carga = $result_carga->fetch_assoc();
                $estado_carga = $row_carga['Estado'] ?? 1;
                $ht_carga = $row_carga['HT'] ?? 1;
                
                error_log("Estado carga: $estado_carga, HT: $ht_carga");
                
                while ($row_stock = $result_stock->fetch_assoc()) {
                    $usar_malote = false;
                    
                    if ($opcao == 'ambos') {
                        $usar_malote = true;
                    } elseif ($opcao == '1a' && $row_stock['Part_qual'] == 1) {
                        $usar_malote = true;
                    } elseif ($opcao == '2a' && $row_stock['Part_qual'] == 2) {
                        $usar_malote = true;
                    }
                    
                    if ($usar_malote) {
                        // Estado dos malotes de stock que passam para a carga:
                        //  - carga sem HT                          -> 7 (pronto a carregar)
                        //  - carga com HT e malote SEM passaporte  -> 3 (aguarda tratamento HT)
                        //  - carga com HT e malote COM passaporte  -> mantém o estado em que está (já está no circuito do HT)
                        $tem_passaporte = !empty($row_stock['Passaporte']);
                        if ($ht_carga == 0) {
                            $novo_estado = 7;
                        } elseif ($tem_passaporte) {
                            $novo_estado = (int) $row_stock['Estado'];
                        } else {
                            $novo_estado = 3;
                        }
                        
                        $update_sql = "UPDATE tblmalotes SET Carga = ?, Estado = ? WHERE MaloteID = ?";
                        $stmt_update = $link->prepare($update_sql);
                        $stmt_update->bind_param("iii", $cargaid, $novo_estado, $row_stock['MaloteID']);
                        $stmt_update->execute();
                        $malotes_usados++;
                        error_log("Malote {$row_stock['MaloteID']} adicionado à carga $cargaid");
                    } else {
                        $malotes_ignorados++;
                    }
                }
                $stmt_carga->close();
            }
            $stmt_stock->close();
        } else {
            // Opção 'nenhum' - contar malotes ignorados
            $sql_stock = "SELECT COUNT(*) as total FROM tblmalotes 
                          WHERE Carga IS NULL 
                          AND medida_part = ? 
                          AND Estado IN (3, 4, 5, 6, 7)";
            $stmt_stock = $link->prepare($sql_stock);
            $stmt_stock->bind_param("s", $medida_part);
            $stmt_stock->execute();
            $result_stock = $stmt_stock->get_result();
            $row_stock = $result_stock->fetch_assoc();
            $malotes_ignorados = $row_stock['total'] ?? 0;
            $stmt_stock->close();
            error_log("Opção 'nenhum' - $malotes_ignorados malotes ignorados");
        }
        
        $link->commit();
        
        unset($_SESSION['stock_malotes']);
        
        echo "<script>
            window.location.href = '" . $_SERVER['PHP_SELF'] . "?carga=$cargaid';
        </script>";
        exit;
        
    } catch (Exception $e) {
        $link->rollback();
        error_log("ERRO: " . $e->getMessage());
        echo "<script>
            alert('Erro ao processar: " . addslashes($e->getMessage()) . "');
            window.location.href = '" . $_SERVER['PHP_SELF'] . "?carga=$cargaid';
        </script>";
        exit;
    }
}

// ============================================
// PROCESSAMENTO DE FORMULÁRIOS
// ============================================
if ($is_editnprod_action) {
    
    function recalcularStringsMalote($part_num, $part_length, $part_width, $part_thick, $part_qual,
                                      $trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual) {
        
        if ($trav_num == 0) {
            $trav_qual = $trav_num = $trav_length = $trav_width = $trav_thick = null;
        }
        
        if ($part_qual == 1) {
            $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick}";
        } else {
            $partsize = "{$part_num}p {$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
        }
        
        if ($trav_qual == 1) {
            $travsize = ($trav_num > 0) ? "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick}" : "";
        } else {
            $travsize = ($trav_num > 0) ? "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª" : "";
        }
        
        $mal_partsize = "{$part_length}X{$part_width}X{$part_thick} {$part_qual}ª";
        $mal_travsize = ($trav_num > 0) ? "{$trav_length}X{$trav_width}X{$trav_thick} {$trav_qual}ª" : "";
        $medida_part = "{$part_length}X{$part_width}X{$part_thick}";
        $medida_trav = ($trav_num > 0) ? "{$trav_length}X{$trav_width}X{$trav_thick}" : "";
        
        return [
            'partsize' => $partsize,
            'travsize' => $travsize,
            'mal_partsize' => $mal_partsize,
            'mal_travsize' => $mal_travsize,
            'medida_part' => $medida_part,
            'medida_trav' => $medida_trav
        ];
    }

    function calcularCubico($quantidade, $part_num, $part_length, $part_width, $part_thick,
                            $trav_num, $trav_length, $trav_width, $trav_thick) {
        if ($quantidade <= 0 || $part_num <= 0 || $part_length <= 0 || 
            $part_width <= 0 || $part_thick <= 0) {
            return 0;
        }
        
        $volume_parte = $part_num * $part_length * $part_width * $part_thick;
        $volume_trav = $trav_num * $trav_length * $trav_width * $trav_thick;
        $cubico_total_mm3 = $quantidade * ($volume_parte + $volume_trav);
        
        return $cubico_total_mm3 / 1000000000;
    }

    // Processar adição de novo malote
    if (isset($_POST['add_malote_nprod'])) {
        $nprod_id = intval($_POST['nprod_id']);
        
        $quantidade = !empty($_POST['quantidade']) ? intval($_POST['quantidade']) : 20;
        $segunda = isset($_POST['segunda']) ? intval($_POST['segunda']) : 0;
        $maxsegunda = !empty($_POST['maxsegunda']) ? intval($_POST['maxsegunda']) : 0;
        $peso = !empty($_POST['peso']) ? intval($_POST['peso']) : 0;
        $completa = isset($_POST['completa']) ? intval($_POST['completa']) : 0;
        
        $part_num = !empty($_POST['part_num']) ? intval($_POST['part_num']) : 1;
        $part_length = intval($_POST['part_length']);
        $part_width = intval($_POST['part_width']);
        $part_thick = intval($_POST['part_thick']);
        $part_qual = isset($_POST['part_qual']) ? intval($_POST['part_qual']) : 1;
        
        $trav_num = !empty($_POST['trav_num']) ? intval($_POST['trav_num']) : 0;
        $trav_length = !empty($_POST['trav_length']) ? intval($_POST['trav_length']) : 0;
        $trav_width = !empty($_POST['trav_width']) ? intval($_POST['trav_width']) : 0;
        $trav_thick = !empty($_POST['trav_thick']) ? intval($_POST['trav_thick']) : 0;
        $trav_qual = !empty($_POST['trav_qual']) ? intval($_POST['trav_qual']) : 0;
        
        $errors = [];
        
        if ($part_length <= 0) $errors[] = "Comprimento é obrigatório";
        if ($part_width <= 0) $errors[] = "Largura é obrigatória";
        if ($part_thick <= 0) $errors[] = "Espessura é obrigatória";
        
        if (count($errors) > 0) {
            $error_msg = implode("\\n", $errors);
            echo "<script>alert('Erro de validação:\\n{$error_msg}'); window.history.back();</script>";
            exit;
        }
        
        $strings = recalcularStringsMalote(
            $part_num, $part_length, $part_width, $part_thick, $part_qual,
            $trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual
        );
        
        $cubico = calcularCubico(
            $quantidade, $part_num, $part_length, $part_width, $part_thick,
            $trav_num, $trav_length, $trav_width, $trav_thick
        );
        
        // ============================================
        // VERIFICAR SE EXISTEM MALOTES EM STOCK
        // ============================================
        $medida_part = $strings['medida_part'];
        
        $sql_stock = "SELECT MaloteID, Passaporte, Part_qual, Partsize, Travsize, Estado 
                      FROM tblmalotes 
                      WHERE Carga IS NULL 
                      AND medida_part = ? 
                      AND Estado IN (3, 4, 5, 6, 7)";
        $stmt_stock = $link->prepare($sql_stock);
        $stmt_stock->bind_param("s", $medida_part);
        $stmt_stock->execute();
        $result_stock = $stmt_stock->get_result();
        
        $malotes_1a = [];
        $malotes_2a = [];
        
        while ($row_stock = $result_stock->fetch_assoc()) {
            if ($row_stock['Part_qual'] == 1) {
                $malotes_1a[] = $row_stock;
            } else {
                $malotes_2a[] = $row_stock;
            }
        }
        
        $total_1a = count($malotes_1a);
        $total_2a = count($malotes_2a);
        
        // Se existem malotes em stock, guardar na sessão e redirecionar
        if ($total_1a > 0 || $total_2a > 0) {
            $_SESSION['stock_malotes'] = [
                'medida_part' => $medida_part,
                'malotes_1a' => $malotes_1a,
                'malotes_2a' => $malotes_2a,
                'total_1a' => $total_1a,
                'total_2a' => $total_2a,
                'nprod_id' => $nprod_id,
                'quantidade' => $quantidade,
                'segunda' => $segunda,
                'maxsegunda' => $maxsegunda,
                'peso' => $peso,
                'cubico' => $cubico,
                'completa' => $completa,
                'part_num' => $part_num,
                'part_length' => $part_length,
                'part_width' => $part_width,
                'part_thick' => $part_thick,
                'part_qual' => $part_qual,
                'trav_num' => $trav_num,
                'trav_length' => $trav_length,
                'trav_width' => $trav_width,
                'trav_thick' => $trav_thick,
                'trav_qual' => $trav_qual,
                'strings' => $strings
            ];
            
            echo "<script>window.location.href = window.location.href + '&show_stock_modal=1';</script>";
            exit;
        }
        
        // Se não existem malotes em stock, adicionar normalmente
        $username = isset($_SESSION['username']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $_SESSION['username']) : 'System';
        $currentTime = date('Y-m-d H:i:s');
        
        $sql_insert = "INSERT INTO tblmalotesnprod (
                        Nprod, Qty, segunda, maxsegunda, peso, cubico, completa,
                        Part_num, Part_length, Part_width, Part_thick, Part_qual,
                        Trav_num, Trav_length, Trav_width, Trav_thick, Trav_qual,
                        Partsize, Travsize, Mal_Partsize, Mal_Travsize, medida_part, medida_trav,
                        Estado, created_by, created_at, edited_by, edited_at
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?, ?,
                        1, ?, ?, ?, ?
                    )";
        
        $stmt_insert = $link->prepare($sql_insert);
        $stmt_insert->bind_param("iiiiidiiiiiiiiiiissssssssss", 
            $nprod_id, $quantidade, $segunda, $maxsegunda, $peso, $cubico, $completa,
            $part_num, $part_length, $part_width, $part_thick, $part_qual,
            $trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual,
            $strings['partsize'], $strings['travsize'],
            $strings['mal_partsize'], $strings['mal_travsize'],
            $strings['medida_part'], $strings['medida_trav'],
            $username, $currentTime, $username, $currentTime);
        
        if ($stmt_insert->execute()) {
            echo "<script>window.location.href = window.location.href;</script>";
        } else {
            error_log("Erro ao adicionar medida: " . $stmt_insert->error);
            $_SESSION['error_message'] = "Erro ao adicionar medida. Tente novamente.";
            echo "<script>alert('Erro ao adicionar. Contate o administrador.'); window.history.back();</script>";
        }
        $stmt_insert->close();
        exit;
    }

    // Processar atualização de malote
    if (isset($_POST['update_malote_nprod'])) {
        $malote_id = intval($_POST['malote_id']);
        
        $quantidade = !empty($_POST['quantidade']) ? intval($_POST['quantidade']) : 20;
        $segunda = isset($_POST['segunda']) ? intval($_POST['segunda']) : 0;
        $maxsegunda = !empty($_POST['maxsegunda']) ? intval($_POST['maxsegunda']) : 0;
        $peso = !empty($_POST['peso']) ? intval($_POST['peso']) : 0;
        $completa = isset($_POST['completa']) ? intval($_POST['completa']) : 0;
        
        $part_num = !empty($_POST['part_num']) ? intval($_POST['part_num']) : 1;
        $part_length = intval($_POST['part_length']);
        $part_width = intval($_POST['part_width']);
        $part_thick = intval($_POST['part_thick']);
        $part_qual = isset($_POST['part_qual']) ? intval($_POST['part_qual']) : 1;
        
        $trav_num = !empty($_POST['trav_num']) ? intval($_POST['trav_num']) : 0;
        $trav_length = !empty($_POST['trav_length']) ? intval($_POST['trav_length']) : 0;
        $trav_width = !empty($_POST['trav_width']) ? intval($_POST['trav_width']) : 0;
        $trav_thick = !empty($_POST['trav_thick']) ? intval($_POST['trav_thick']) : 0;
        $trav_qual = !empty($_POST['trav_qual']) ? intval($_POST['trav_qual']) : 0;
        
        $errors = [];
        
        if ($part_length <= 0) $errors[] = "Comprimento é obrigatório";
        if ($part_width <= 0) $errors[] = "Largura é obrigatória";
        if ($part_thick <= 0) $errors[] = "Espessura é obrigatória";
        
        if (count($errors) > 0) {
            $error_msg = implode("\\n", $errors);
            echo "<script>alert('Erro de validação:\\n{$error_msg}'); window.history.back();</script>";
            exit;
        }
        
        $strings = recalcularStringsMalote(
            $part_num, $part_length, $part_width, $part_thick, $part_qual,
            $trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual
        );
        
        $cubico = calcularCubico(
            $quantidade, $part_num, $part_length, $part_width, $part_thick,
            $trav_num, $trav_length, $trav_width, $trav_thick
        );
        
        $username = isset($_SESSION['username']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $_SESSION['username']) : 'System';
        $currentTime = date('Y-m-d H:i:s');
        
        // REMOVER Estado = 1 do UPDATE e manter o estado atual
        $sql_update = "UPDATE tblmalotesnprod SET 
                    Qty = ?, segunda = ?, maxsegunda = ?, peso = ?, cubico = ?, completa = ?,
                    Part_num = ?, Part_length = ?, Part_width = ?, Part_thick = ?, Part_qual = ?,
                    Trav_num = ?, Trav_length = ?, Trav_width = ?, Trav_thick = ?, Trav_qual = ?,
                    Partsize = ?, Travsize = ?, Mal_Partsize = ?, Mal_Travsize = ?,
                    medida_part = ?, medida_trav = ?,
                    edited_by = ?, edited_at = ?
                    WHERE MaloteID = ?";
        
        $stmt_update = $link->prepare($sql_update);
        if (!$stmt_update) {
            error_log("Erro na preparação do UPDATE: " . $link->error);
            echo "<script>alert('Erro ao preparar atualização. Contate o administrador.'); window.history.back();</script>";
            exit;
        }
        
        $stmt_update->bind_param("iiiidiiiiiiiiiiissssssssi", 
            $quantidade, $segunda, $maxsegunda, $peso, $cubico, $completa,
            $part_num, $part_length, $part_width, $part_thick, $part_qual,
            $trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual,
            $strings['partsize'], $strings['travsize'],
            $strings['mal_partsize'], $strings['mal_travsize'],
            $strings['medida_part'], $strings['medida_trav'],
            $username, $currentTime, $malote_id);
        
        if ($stmt_update->execute()) {
            echo "<script>window.location.href = window.location.href;</script>";
        } else {
            error_log("Erro ao atualizar malote {$malote_id}: " . $stmt_update->error);
            $_SESSION['error_message'] = "Erro ao atualizar malote. Tente novamente.";
            echo "<script>alert('Erro ao atualizar. Contate o administrador.'); window.history.back();</script>";
        }
        $stmt_update->close();
        exit;
    }

    // Processar remoção de malote
    if (isset($_POST['remove_malote_nprod'])) {
        $malote_id = intval($_POST['malote_id']);
        
        $username = isset($_SESSION['username']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $_SESSION['username']) : 'System';
        $currentTime = date('Y-m-d H:i:s');
        
        $sql_update = "UPDATE tblmalotesnprod SET Estado = 0, edited_by = ?, edited_at = ? WHERE MaloteID = ?";
        $stmt_update = $link->prepare($sql_update);
        $stmt_update->bind_param("ssi", $username, $currentTime, $malote_id);
        
        if ($stmt_update->execute()) {
            echo "<script>window.location.href = window.location.href;</script>";
        } else {
            error_log("Erro ao remover malote {$malote_id}: " . $stmt_update->error);
            $_SESSION['error_message'] = "Erro ao remover malote. Tente novamente.";
            echo "<script>alert('Erro ao remover. Contate o administrador.'); window.history.back();</script>";
        }
        $stmt_update->close();
        exit;
    }
}

// ============================================
// CÓDIGO DE EXIBIÇÃO
// ============================================

function formatarVisualizacaoMadeira($part_num, $part_length, $part_width, $part_thick, $part_qual) {
    return "{$part_num}p {$part_length}X{$part_width}X{$part_thick}";
}

function formatarVisualizacaoTravamento($trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual) {
    if ($trav_num <= 0 || $trav_length <= 0 || $trav_width <= 0 || $trav_thick <= 0) {
        return "";
    }
    return "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick}";
}

// Usar a variável isolada $nprodid_isolated para a consulta
$sql_malotes_nprod = "SELECT * FROM tblmalotesnprod WHERE Nprod = ? AND Estado != 0 ORDER BY MaloteID DESC";
$stmt_malotes = $link->prepare($sql_malotes_nprod);
$stmt_malotes->bind_param("i", $nprodid_isolated);
$stmt_malotes->execute();
$result_malotes = $stmt_malotes->get_result();

$malotes_array = [];
if ($result_malotes && $result_malotes->num_rows > 0) {
    while ($row = $result_malotes->fetch_assoc()) {
        $malotes_array[] = $row;
    }
    $result_malotes->data_seek(0);
}

// Exibir mensagens de sessão
if (isset($_SESSION['error_message'])) {
    echo "<script>alert('" . htmlspecialchars($_SESSION['error_message'], ENT_QUOTES) . "');</script>";
    unset($_SESSION['error_message']);
}
?>

<style>
    .switch {
        position: relative;
        display: inline-block;
        width: 36px;
        height: 20px;
        margin: 0;
        vertical-align: middle;
    }
    .switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }
    .slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #dc3545;
        transition: .2s;
        border-radius: 20px;
    }
    .slider:before {
        position: absolute;
        content: "";
        height: 16px;
        width: 16px;
        left: 2px;
        bottom: 2px;
        background-color: white;
        transition: .2s;
        border-radius: 50%;
    }
    input:checked + .slider {
        background-color: #28a745;
    }
    input:focus + .slider {
        box-shadow: 0 0 1px #28a745;
    }
    input:checked + .slider:before {
        transform: translateX(16px);
    }
    .table td {
        vertical-align: middle;
    }
</style>

<div class="card mt-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Medidas na Nota de Produção</h5>
        <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#addMaloteModal">
            <i class="bi bi-plus-circle"></i> Adicionar Medida
        </button>
    </div>
    <div class="card-body">
        <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
            <table class="table table-striped table-hover table-bordered table-sm">
                <thead style="position: sticky; top: 0; background: white; z-index: 1;">
                    <tr>
                        <th>Ações</th>
                        <th>Quant.</th>
                        <th>2ª?</th>
                        <th>Max 2ª</th>
                        <th>Madeira</th>
                        <th>Travamentos</th>
                        <th>Peso (kg)</th>
                        <th>Cúbico (m³)</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($malotes_array)): ?>
                        <?php 
                        $total_qty = 0;
                        $total_peso = 0;
                        $total_cubico = 0;
                        
                        foreach ($malotes_array as $row_malote): 
                            $cubico_m3 = $row_malote['cubico'];
                            if ($cubico_m3 > 1000000) {
                                $cubico_m3 = $cubico_m3 / 1000000000;
                            }
                            
                            $total_qty += $row_malote['Qty'];
                            $total_peso += $row_malote['peso'] * $row_malote['Qty'];
                            $total_cubico += $cubico_m3;
                            
                            $completa_status = $row_malote['completa'] == 1;
                        ?>
                            <tr>
                                <td>
                                    <div class="btn-group btn-group-sm" role="group">
                                        <button type="button" class="btn btn-warning" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#editMaloteModal"
                                                data-malote-id="<?php echo $row_malote['MaloteID']; ?>"
                                                data-quantidade="<?php echo $row_malote['Qty']; ?>"
                                                data-segunda="<?php echo $row_malote['segunda']; ?>"
                                                data-maxsegunda="<?php echo $row_malote['maxsegunda']; ?>"
                                                data-peso="<?php echo $row_malote['peso']; ?>"
                                                data-completa="<?php echo $row_malote['completa']; ?>"
                                                data-part-num="<?php echo $row_malote['Part_num']; ?>"
                                                data-part-length="<?php echo $row_malote['Part_length']; ?>"
                                                data-part-width="<?php echo $row_malote['Part_width']; ?>"
                                                data-part-thick="<?php echo $row_malote['Part_thick']; ?>"
                                                data-part-qual="<?php echo $row_malote['Part_qual']; ?>"
                                                data-trav-num="<?php echo $row_malote['Trav_num']; ?>"
                                                data-trav-length="<?php echo $row_malote['Trav_length']; ?>"
                                                data-trav-width="<?php echo $row_malote['Trav_width']; ?>"
                                                data-trav-thick="<?php echo $row_malote['Trav_thick']; ?>"
                                                data-trav-qual="<?php echo $row_malote['Trav_qual']; ?>"
                                                data-partsize="<?php echo formatarVisualizacaoMadeira($row_malote['Part_num'], $row_malote['Part_length'], $row_malote['Part_width'], $row_malote['Part_thick'], $row_malote['Part_qual']); ?>"
                                                data-travsize="<?php echo formatarVisualizacaoTravamento($row_malote['Trav_num'], $row_malote['Trav_length'], $row_malote['Trav_width'], $row_malote['Trav_thick'], $row_malote['Trav_qual']); ?>">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button type="button" class="btn btn-danger" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#removeMaloteModal"
                                                data-malote-id="<?php echo $row_malote['MaloteID']; ?>"
                                                data-partsize="<?php echo htmlspecialchars($row_malote['Mal_Partsize'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                 </div>
                                <td><?php echo number_format($row_malote['Qty'], 0, ',', '.'); ?></td>
                                <td><?php echo $row_malote['segunda'] ? 'Sim' : 'Não'; ?></td>
                                <td><?php echo $row_malote['maxsegunda']; ?></div>
                                <td><?php echo formatarVisualizacaoMadeira($row_malote['Part_num'], $row_malote['Part_length'], $row_malote['Part_width'], $row_malote['Part_thick'], $row_malote['Part_qual']); ?></td>
                                <td><?php echo formatarVisualizacaoTravamento($row_malote['Trav_num'], $row_malote['Trav_length'], $row_malote['Trav_width'], $row_malote['Trav_thick'], $row_malote['Trav_qual']); ?></td>
                                <td><?php echo number_format($row_malote['peso'], 0, ',', '.'); ?></td>
                                <td><?php echo number_format($cubico_m3, 3, ',', '.'); ?></td>
                                <td>
                                    <label class="switch" title="<?php echo $completa_status ? 'Completa' : 'Incompleta'; ?>">
                                        <input type="checkbox" class="toggle-completa" 
                                               data-malote-id="<?php echo $row_malote['MaloteID']; ?>"
                                               <?php echo $completa_status ? 'checked' : ''; ?>>
                                        <span class="slider"></span>
                                    </label>
                                 </div>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="text-center">Nenhum malote adicionado a esta Nota de Produção</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($malotes_array)): ?>
                <tfoot>
                    <tr>
                        <td><strong>TOTAIS:</strong></td>
                        <td><strong><?php echo number_format($total_qty, 0, ',', '.'); ?></strong></td>
                        <td colspan="4"></td>
                        <td><strong><?php echo number_format($total_peso, 0, ',', '.'); ?> kg</strong></td>
                        <td><strong><?php echo number_format($total_cubico, 3, ',', '.'); ?> m³</strong></td>
                        <td></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<!-- Modal para escolher malotes em stock -->
<div class="modal fade" id="stockMaloteModal" tabindex="-1" aria-labelledby="stockMaloteModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post" id="stockMaloteForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="stockMaloteModalLabel">⚠️ Malotes em Stock Encontrados</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="use_stock_malotes" value="1">
                    <input type="hidden" name="nprod_id" id="stock_nprod_id" value="">
                    <input type="hidden" name="cargaid" id="stock_cargaid" value="">
                    <input type="hidden" name="medida_part" id="stock_medida_part" value="">
                    <input type="hidden" name="quantidade" id="stock_quantidade" value="">
                    <input type="hidden" name="segunda" id="stock_segunda" value="">
                    <input type="hidden" name="maxsegunda" id="stock_maxsegunda" value="">
                    <input type="hidden" name="peso" id="stock_peso" value="">
                    <input type="hidden" name="cubico" id="stock_cubico" value="">
                    <input type="hidden" name="completa" id="stock_completa" value="">
                    <input type="hidden" name="part_num" id="stock_part_num" value="">
                    <input type="hidden" name="part_length" id="stock_part_length" value="">
                    <input type="hidden" name="part_width" id="stock_part_width" value="">
                    <input type="hidden" name="part_thick" id="stock_part_thick" value="">
                    <input type="hidden" name="part_qual" id="stock_part_qual" value="">
                    <input type="hidden" name="trav_num" id="stock_trav_num" value="">
                    <input type="hidden" name="trav_length" id="stock_trav_length" value="">
                    <input type="hidden" name="trav_width" id="stock_trav_width" value="">
                    <input type="hidden" name="trav_thick" id="stock_trav_thick" value="">
                    <input type="hidden" name="trav_qual" id="stock_trav_qual" value="">
                    <input type="hidden" name="strings" id="stock_strings" value="">
                    
                    <div class="alert alert-info">
                        <p><strong>🔍 Encontrados malotes em stock!</strong></p>
                        <p>Está a adicionar uma nova medida à Nota de Produção, mas já existem malotes desta medida na madeira sem cliente.</p>
                        <p>O que pretende fazer?</p>
                    </div>
                    
                    <div class="row">
                        <div class="col-6">
                            <div class="card">
                                <div class="card-header bg-success text-white">
                                    <strong>Madeira de 1ª</strong>
                                    <span class="badge bg-light text-dark float-end" id="stock_total_1a">0</span>
                                </div>
                                <div class="card-body" style="max-height: 200px; overflow-y: auto;">
                                    <div id="stock_lista_1a">
                                        <p class="text-muted">Nenhum malote de 1ª em stock.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="card">
                                <div class="card-header bg-warning text-dark">
                                    <strong>Madeira de 2ª</strong>
                                    <span class="badge bg-dark text-white float-end" id="stock_total_2a">0</span>
                                </div>
                                <div class="card-body" style="max-height: 200px; overflow-y: auto;">
                                    <div id="stock_lista_2a">
                                        <p class="text-muted">Nenhum malote de 2ª em stock.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-3">
                        <label class="form-label"><strong>Escolha uma opção:</strong></label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="opcao" id="opcao_ambos" value="ambos" checked>
                            <label class="form-check-label" for="opcao_ambos">
                                <strong>Usar todos</strong> - Adicionar todos os malotes em stock à carga
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="opcao" id="opcao_1a" value="1a">
                            <label class="form-check-label" for="opcao_1a">
                                <strong>Usar apenas 1ª</strong> - Adicionar apenas os malotes de 1ª
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="opcao" id="opcao_2a" value="2a">
                            <label class="form-check-label" for="opcao_2a">
                                <strong>Usar apenas 2ª</strong> - Adicionar apenas os malotes de 2ª
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="opcao" id="opcao_nenhum" value="nenhum">
                            <label class="form-check-label" for="opcao_nenhum">
                                <strong>Ignorar stock</strong> - Apenas adicionar à Nota de Produção
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-success" id="btnUseStockMalotes">
                        <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                        Confirmar
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal para Adicionar Medida -->
<div class="modal fade" id="addMaloteModal" tabindex="-1" aria-labelledby="addMaloteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post" id="addMaloteForm">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="addMaloteModalLabel">Adicionar Medida</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <input type="hidden" name="add_malote_nprod" value="1">
                    <input type="hidden" name="nprod_id" value="<?php echo $nprodid_isolated; ?>">
                    
                    <div class="row g-2 mb-2">
                        <div class="col-3">
                            <label class="form-label small">Quantidade</label>
                            <input type="number" step="1" name="quantidade" id="add_quantidade" class="form-control form-control-sm" value="20" min="1">
                        </div>
                        <div class="col-3">
                            <label class="form-label small">2ª Qualidade?</label>
                            <select name="segunda" id="add_segunda" class="form-select form-select-sm">
                                <option value="0" selected>Não</option>
                                <option value="1">Sim</option>
                            </select>
                        </div>
                        <div class="col-3">
                            <label class="form-label small">Max 2ª</label>
                            <input type="number" step="1" name="maxsegunda" id="add_maxsegunda" class="form-control form-control-sm" min="0" max="100" value="0">
                        </div>
                        <div class="col-3">
                            <label class="form-label small">Peso (kg)</label>
                            <input type="number" step="1" name="peso" id="add_peso" class="form-control form-control-sm" value="0" min="0">
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <div class="border p-2 rounded">
                                <div class="fw-bold small mb-1">Madeira</div>
                                <div class="row g-1">
                                    <div class="col-4">
                                        <label class="form-label small">Nº Peças</label>
                                        <input type="number" step="1" name="part_num" id="add_part_num" class="form-control form-control-sm" value="1" min="1">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small text-danger">Comp. (mm)*</label>
                                        <input type="number" step="1" name="part_length" id="add_part_length" class="form-control form-control-sm" min="1" placeholder="mm">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small text-danger">Larg. (mm)*</label>
                                        <input type="number" step="1" name="part_width" id="add_part_width" class="form-control form-control-sm" min="1" placeholder="mm">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small text-danger">Esp. (mm)*</label>
                                        <input type="number" step="1" name="part_thick" id="add_part_thick" class="form-control form-control-sm" min="1" placeholder="mm">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small">Qualidade</label>
                                        <select name="part_qual" id="add_part_qual" class="form-select form-select-sm">
                                            <option value="1">1ª</option>
                                            <option value="2">2ª</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-6">
                            <div class="border p-2 rounded">
                                <div class="fw-bold small mb-1">Travamentos (opcional)</div>
                                <div class="row g-1">
                                    <div class="col-4">
                                        <label class="form-label small">Nº Peças</label>
                                        <input type="number" step="1" name="trav_num" id="add_trav_num" class="form-control form-control-sm" value="0" min="0">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small">Comp. (mm)</label>
                                        <input type="number" step="1" name="trav_length" id="add_trav_length" class="form-control form-control-sm" value="0" min="0" placeholder="mm">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small">Larg. (mm)</label>
                                        <input type="number" step="1" name="trav_width" id="add_trav_width" class="form-control form-control-sm" value="0" min="0" placeholder="mm">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small">Esp. (mm)</label>
                                        <input type="number" step="1" name="trav_thick" id="add_trav_thick" class="form-control form-control-sm" value="0" min="0" placeholder="mm">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small">Qualidade</label>
                                        <select name="trav_qual" id="add_trav_qual" class="form-select form-select-sm">
                                            <option value="0" selected></option>
                                            <option value="1">1ª</option>
                                            <option value="2">2ª</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-light p-2 rounded small">
                        <div class="row g-2">
                            <div class="col-4">
                                <span class="fw-bold">Madeira:</span> <span id="add_preview_partsize">---</span>
                            </div>
                            <div class="col-4">
                                <span class="fw-bold">Total Peças:</span> <span id="add_preview_totalpecas">0</span>
                            </div>
                            <div class="col-4">
                                <span class="fw-bold">Cúbico:</span> <span id="add_preview_cubico">0,000</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-sm btn-primary" id="btnAddMalote">
                        <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                        Adicionar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal para Editar Malote -->
<div class="modal fade" id="editMaloteModal" tabindex="-1" aria-labelledby="editMaloteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post" id="editMaloteForm">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="editMaloteModalLabel">Editar Malote</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <input type="hidden" name="update_malote_nprod" value="1">
                    <input type="hidden" name="malote_id" id="edit_malote_id">
                    <input type="hidden" name="completa" id="edit_completa" value="0">
                    
                    <div class="row g-2 mb-2">
                        <div class="col-3">
                            <label class="form-label small">Quantidade</label>
                            <input type="number" step="1" name="quantidade" id="edit_quantidade" class="form-control form-control-sm" min="1">
                        </div>
                        <div class="col-3">
                            <label class="form-label small">2ª Qualidade?</label>
                            <select name="segunda" id="edit_segunda" class="form-select form-select-sm">
                                <option value="0">Não</option>
                                <option value="1">Sim</option>
                            </select>
                        </div>
                        <div class="col-3">
                            <label class="form-label small">Max 2ª</label>
                            <input type="number" step="1" name="maxsegunda" id="edit_maxsegunda" class="form-control form-control-sm" min="0" max="100">
                        </div>
                        <div class="col-3">
                            <label class="form-label small">Peso (kg)</label>
                            <input type="number" step="1" name="peso" id="edit_peso" class="form-control form-control-sm" min="0">
                        </div>
                    </div>
                    
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <div class="border p-2 rounded">
                                <div class="fw-bold small mb-1">Madeira</div>
                                <div class="row g-1">
                                    <div class="col-4">
                                        <label class="form-label small">Nº Peças</label>
                                        <input type="number" step="1" name="part_num" id="edit_part_num" class="form-control form-control-sm" min="1">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small text-danger">Comp. (mm)*</label>
                                        <input type="number" step="1" name="part_length" id="edit_part_length" class="form-control form-control-sm" min="1" placeholder="mm">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small text-danger">Larg. (mm)*</label>
                                        <input type="number" step="1" name="part_width" id="edit_part_width" class="form-control form-control-sm" min="1" placeholder="mm">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small text-danger">Esp. (mm)*</label>
                                        <input type="number" step="1" name="part_thick" id="edit_part_thick" class="form-control form-control-sm" min="1" placeholder="mm">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small">Qualidade</label>
                                        <select name="part_qual" id="edit_part_qual" class="form-select form-select-sm">
                                            <option value="1">1ª</option>
                                            <option value="2">2ª</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-6">
                            <div class="border p-2 rounded">
                                <div class="fw-bold small mb-1">Travamentos (opcional)</div>
                                <div class="row g-1">
                                    <div class="col-4">
                                        <label class="form-label small">Nº Peças</label>
                                        <input type="number" step="1" name="trav_num" id="edit_trav_num" class="form-control form-control-sm" value="0" min="0">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small">Comp. (mm)</label>
                                        <input type="number" step="1" name="trav_length" id="edit_trav_length" class="form-control form-control-sm" value="0" min="0" placeholder="mm">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small">Larg. (mm)</label>
                                        <input type="number" step="1" name="trav_width" id="edit_trav_width" class="form-control form-control-sm" value="0" min="0" placeholder="mm">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small">Esp. (mm)</label>
                                        <input type="number" step="1" name="trav_thick" id="edit_trav_thick" class="form-control form-control-sm" value="0" min="0" placeholder="mm">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small">Qualidade</label>
                                        <select name="trav_qual" id="edit_trav_qual" class="form-select form-select-sm">
                                            <option value="0" selected></option>
                                            <option value="1">1ª</option>
                                            <option value="2">2ª</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-light p-2 rounded small">
                        <div class="row g-2">
                            <div class="col-3">
                                <span class="fw-bold">Madeira:</span> <span id="edit_preview_partsize">---</span>
                            </div>
                            <div class="col-3">
                                <span class="fw-bold">Total Peças:</span> <span id="edit_preview_totalpecas">0</span>
                            </div>
                            <div class="col-3">
                                <span class="fw-bold">Cúbico:</span> <span id="edit_preview_cubico">0,000</span>
                            </div>
                            <div class="col-3">
                                <span class="fw-bold">Peso Total:</span> <span id="edit_preview_pesototal">0 kg</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-sm btn-primary" id="btnSaveMalote">
                        <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                        Salvar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal para Remover Malote -->
<div class="modal fade" id="removeMaloteModal" tabindex="-1" aria-labelledby="removeMaloteModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" id="removeMaloteForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="removeMaloteModalLabel">Remover Malote</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="remove_malote_nprod" value="1">
                    <input type="hidden" name="malote_id" id="remove_malote_id">
                    
                    <div class="alert alert-warning">
                        <p>Tem certeza que deseja remover o malote <strong id="remove_partsize"></strong> desta Nota de Produção?</p>
                        <p class="text-danger mb-0">⚠️ Esta ação não pode ser desfeita!</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger" id="btnRemoveMalote">
                        <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                        Remover
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function recalcularPesoTotalEditPreview() {
    var quantidade = parseInt(document.getElementById('edit_quantidade').value) || 0;
    var peso = parseInt(document.getElementById('edit_peso').value) || 0;
    var pesoTotal = quantidade * peso;
    
    document.getElementById('edit_preview_pesototal').innerHTML = pesoTotal.toLocaleString('pt-PT', { minimumFractionDigits: 0, maximumFractionDigits: 0 }) + ' kg';
}

function recalcularCubicoAddPreview() {
    var quantidade = parseInt(document.getElementById('add_quantidade').value) || 0;
    var part_num = parseInt(document.getElementById('add_part_num').value) || 0;
    var part_length = parseInt(document.getElementById('add_part_length').value) || 0;
    var part_width = parseInt(document.getElementById('add_part_width').value) || 0;
    var part_thick = parseInt(document.getElementById('add_part_thick').value) || 0;
    var trav_num = parseInt(document.getElementById('add_trav_num').value) || 0;
    var trav_length = parseInt(document.getElementById('add_trav_length').value) || 0;
    var trav_width = parseInt(document.getElementById('add_trav_width').value) || 0;
    var trav_thick = parseInt(document.getElementById('add_trav_thick').value) || 0;
    
    if (quantidade <= 0 || part_num <= 0 || part_length <= 0 || part_width <= 0 || part_thick <= 0) {
        document.getElementById('add_preview_cubico').innerHTML = '0,000 m³';
        return;
    }
    
    var volumeParte = part_num * part_length * part_width * part_thick;
    var volumeTrav = trav_num * trav_length * trav_width * trav_thick;
    var cubicoTotalMM3 = quantidade * (volumeParte + volumeTrav);
    var cubicoM3 = cubicoTotalMM3 / 1000000000;
    
    document.getElementById('add_preview_cubico').innerHTML = cubicoM3.toLocaleString('pt-PT', { minimumFractionDigits: 3, maximumFractionDigits: 3 }) + ' m³';
}

function atualizarPreviewAdd() {
    var part_num = parseInt(document.getElementById('add_part_num').value) || 0;
    var part_length = parseInt(document.getElementById('add_part_length').value) || 0;
    var part_width = parseInt(document.getElementById('add_part_width').value) || 0;
    var part_thick = parseInt(document.getElementById('add_part_thick').value) || 0;
    var part_qual = document.getElementById('add_part_qual').value;
    var quantidade = parseInt(document.getElementById('add_quantidade').value) || 0;
    
    // Calcular total de peças
    var totalPecas = part_num * quantidade;
    
    // Preview da madeira
    var previewPartsize;
    if (part_qual == '1') {
        previewPartsize = part_num + 'p ' + part_length + 'X' + part_width + 'X' + part_thick;
    } else {
        previewPartsize = part_num + 'p ' + part_length + 'X' + part_width + 'X' + part_thick + ' ' + part_qual + 'ª';
    }
    
    document.getElementById('add_preview_partsize').innerHTML = previewPartsize;
    document.getElementById('add_preview_totalpecas').innerHTML = totalPecas.toLocaleString('pt-PT');
    
    recalcularCubicoAddPreview();
}

function recalcularCubicoEditPreview() {
    var quantidade = parseInt(document.getElementById('edit_quantidade').value) || 0;
    var part_num = parseInt(document.getElementById('edit_part_num').value) || 0;
    var part_length = parseInt(document.getElementById('edit_part_length').value) || 0;
    var part_width = parseInt(document.getElementById('edit_part_width').value) || 0;
    var part_thick = parseInt(document.getElementById('edit_part_thick').value) || 0;
    var trav_num = parseInt(document.getElementById('edit_trav_num').value) || 0;
    var trav_length = parseInt(document.getElementById('edit_trav_length').value) || 0;
    var trav_width = parseInt(document.getElementById('edit_trav_width').value) || 0;
    var trav_thick = parseInt(document.getElementById('edit_trav_thick').value) || 0;
    
    if (quantidade <= 0 || part_num <= 0 || part_length <= 0 || part_width <= 0 || part_thick <= 0) {
        document.getElementById('edit_preview_cubico').innerHTML = '0,000 m³';
        return;
    }
    
    var volumeParte = part_num * part_length * part_width * part_thick;
    var volumeTrav = trav_num * trav_length * trav_width * trav_thick;
    var cubicoTotalMM3 = quantidade * (volumeParte + volumeTrav);
    var cubicoM3 = cubicoTotalMM3 / 1000000000;
    
    document.getElementById('edit_preview_cubico').innerHTML = cubicoM3.toLocaleString('pt-PT', { minimumFractionDigits: 3, maximumFractionDigits: 3 }) + ' m³';
}

function atualizarPreviewEdit() {
    var part_num = parseInt(document.getElementById('edit_part_num').value) || 0;
    var part_length = parseInt(document.getElementById('edit_part_length').value) || 0;
    var part_width = parseInt(document.getElementById('edit_part_width').value) || 0;
    var part_thick = parseInt(document.getElementById('edit_part_thick').value) || 0;
    var part_qual = document.getElementById('edit_part_qual').value;
    var quantidade = parseInt(document.getElementById('edit_quantidade').value) || 0;
    
    // Calcular total de peças
    var totalPecas = part_num * quantidade;
    
    // Preview da madeira
    var previewPartsize;
    if (part_qual == '1') {
        previewPartsize = part_num + 'p ' + part_length + 'X' + part_width + 'X' + part_thick;
    } else {
        previewPartsize = part_num + 'p ' + part_length + 'X' + part_width + 'X' + part_thick + ' ' + part_qual + 'ª';
    }
    
    document.getElementById('edit_preview_partsize').innerHTML = previewPartsize;
    document.getElementById('edit_preview_totalpecas').innerHTML = totalPecas.toLocaleString('pt-PT');
    
    recalcularCubicoEditPreview();
    recalcularPesoTotalEditPreview();
}

function showSpinner(button) {
    var spinner = button.querySelector('.spinner-border');
    if (spinner) {
        spinner.classList.remove('d-none');
    }
    button.disabled = true;
    button.classList.add('btn-loading');
}

function hideSpinner(button) {
    var spinner = button.querySelector('.spinner-border');
    if (spinner) {
        spinner.classList.add('d-none');
    }
    button.disabled = false;
    button.classList.remove('btn-loading');
}

document.addEventListener('DOMContentLoaded', function() {
    document.body.addEventListener('change', function(e) {
        var toggle = e.target;
        
        if (toggle.classList && toggle.classList.contains('toggle-completa')) {
            var maloteId = toggle.getAttribute('data-malote-id');
            var completa = toggle.checked ? 1 : 0;
            
            toggle.disabled = true;
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', window.location.href, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onload = function() {
                if (xhr.status === 200) {
                    try {
                        var response = JSON.parse(xhr.responseText);
                        if (response.success) {
                            toggle.parentElement.title = completa === 1 ? 'Completa' : 'Incompleta';
                        } else {
                            toggle.checked = !toggle.checked;
                            alert('Erro: ' + (response.error || 'Erro desconhecido'));
                        }
                    } catch(e) {
                        toggle.checked = !toggle.checked;
                        alert('Erro no servidor');
                    }
                } else {
                    toggle.checked = !toggle.checked;
                    alert('Erro de comunicação: ' + xhr.status);
                }
                toggle.disabled = false;
            };
            
            xhr.onerror = function() {
                toggle.checked = !toggle.checked;
                toggle.disabled = false;
                alert('Erro de rede. Tente novamente.');
            };
            
            var params = 'toggle_completa=1&malote_id=' + encodeURIComponent(maloteId) + '&completa=' + encodeURIComponent(completa);
            xhr.send(params);
        }
    });

    var addForm = document.getElementById('addMaloteForm');
    if (addForm) {
        addForm.addEventListener('submit', function(e) {
            var btn = document.getElementById('btnAddMalote');
            showSpinner(btn);
        });
    }
    
    var editForm = document.getElementById('editMaloteForm');
    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            var btn = document.getElementById('btnSaveMalote');
            showSpinner(btn);
        });
    }
    
    var removeForm = document.getElementById('removeMaloteForm');
    if (removeForm) {
        removeForm.addEventListener('submit', function(e) {
            var btn = document.getElementById('btnRemoveMalote');
            showSpinner(btn);
        });
    }
    
    // ============================================
    // STOCK MODAL - POPULAR COM DADOS DA SESSÃO
    // ============================================
    <?php if (isset($_SESSION['stock_malotes']) && isset($_GET['show_stock_modal'])): ?>
        <?php 
        $stock = $_SESSION['stock_malotes'];
        ?>
        var stockModal = new bootstrap.Modal(document.getElementById('stockMaloteModal'));
        
        document.getElementById('stock_nprod_id').value = '<?php echo $stock['nprod_id']; ?>';
        document.getElementById('stock_medida_part').value = '<?php echo addslashes($stock['medida_part']); ?>';
        document.getElementById('stock_quantidade').value = '<?php echo $stock['quantidade']; ?>';
        document.getElementById('stock_segunda').value = '<?php echo $stock['segunda']; ?>';
        document.getElementById('stock_maxsegunda').value = '<?php echo $stock['maxsegunda']; ?>';
        document.getElementById('stock_peso').value = '<?php echo $stock['peso']; ?>';
        document.getElementById('stock_cubico').value = '<?php echo $stock['cubico']; ?>';
        document.getElementById('stock_completa').value = '<?php echo isset($stock['completa']) ? $stock['completa'] : 0; ?>';
        document.getElementById('stock_part_num').value = '<?php echo $stock['part_num']; ?>';
        document.getElementById('stock_part_length').value = '<?php echo $stock['part_length']; ?>';
        document.getElementById('stock_part_width').value = '<?php echo $stock['part_width']; ?>';
        document.getElementById('stock_part_thick').value = '<?php echo $stock['part_thick']; ?>';
        document.getElementById('stock_part_qual').value = '<?php echo $stock['part_qual']; ?>';
        document.getElementById('stock_trav_num').value = '<?php echo $stock['trav_num']; ?>';
        document.getElementById('stock_trav_length').value = '<?php echo $stock['trav_length']; ?>';
        document.getElementById('stock_trav_width').value = '<?php echo $stock['trav_width']; ?>';
        document.getElementById('stock_trav_thick').value = '<?php echo $stock['trav_thick']; ?>';
        document.getElementById('stock_trav_qual').value = '<?php echo $stock['trav_qual']; ?>';
        document.getElementById('stock_strings').value = '<?php echo addslashes(json_encode($stock['strings'])); ?>';
        
        var lista1a = document.getElementById('stock_lista_1a');
        var lista2a = document.getElementById('stock_lista_2a');
        var total1a = <?php echo $stock['total_1a']; ?>;
        var total2a = <?php echo $stock['total_2a']; ?>;
        
        document.getElementById('stock_total_1a').textContent = total1a;
        document.getElementById('stock_total_2a').textContent = total2a;
        
        <?php
        $cargaid_stock = 0;
        $sql_carga_stock = "SELECT CargasID FROM tblcargas WHERE Nprod = " . intval($stock['nprod_id']);
        $result_carga_stock = $link->query($sql_carga_stock);
        if ($row_carga_stock = $result_carga_stock->fetch_assoc()) {
            $cargaid_stock = $row_carga_stock['CargasID'];
        }
        ?>
        document.getElementById('stock_cargaid').value = '<?php echo $cargaid_stock; ?>';
        
        if (total1a > 0) {
            var html1a = '<table class="table table-sm table-striped">';
            html1a += '<thead><tr><th>Passaporte</th><th>Madeira</th><th>Trav.</th></tr></thead>';
            html1a += '<tbody>';
            <?php foreach ($stock['malotes_1a'] as $malote): ?>
                html1a += '<tr>';
                html1a += '<td><?php echo addslashes($malote['Passaporte']) ?: ''; ?></td>';
                html1a += '<td><?php echo addslashes($malote['Partsize']); ?></td>';
                html1a += '<td><?php echo addslashes($malote['Travsize']) ?: ''; ?></td>';
                html1a += '</tr>';
            <?php endforeach; ?>
            html1a += '</tbody></table>';
            lista1a.innerHTML = html1a;
        } else {
            lista1a.innerHTML = '<p class="text-muted">Nenhum malote de 1ª qualidade em stock.</p>';
        }
        
        if (total2a > 0) {
            var html2a = '<table class="table table-sm table-striped">';
            html2a += '<thead><tr><th>Passaporte</th><th>Madeira</th><th>Trav.</th></tr></thead>';
            html2a += '<tbody>';
            <?php foreach ($stock['malotes_2a'] as $malote): ?>
                html2a += '<tr>';
                html2a += '<td><?php echo addslashes($malote['Passaporte']) ?: ''; ?></td>';
                html2a += '<td><?php echo addslashes($malote['Partsize']); ?></td>';
                html2a += '<td><?php echo addslashes($malote['Travsize']) ?: ''; ?></td>';
                html2a += '</tr>';
            <?php endforeach; ?>
            html2a += '</tbody></table>';
            lista2a.innerHTML = html2a;
        } else {
            lista2a.innerHTML = '<p class="text-muted">Nenhum malote de 2ª qualidade em stock.</p>';
        }
        
        stockModal.show();
        
        if (window.history && window.history.replaceState) {
            var newUrl = window.location.href.replace(/[&?]show_stock_modal=1/, '');
            window.history.replaceState({}, document.title, newUrl);
        }
    <?php endif; ?>
    
    // ============================================
    // STOCK MODAL - SUBMIT
    // ============================================
    document.getElementById('stockMaloteForm')?.addEventListener('submit', function(e) {
        var cargaid = document.getElementById('stock_cargaid').value;
        
        if (!cargaid || cargaid == '0') {
            alert('Erro: Carga não encontrada! Verifique se a carga está associada à nota de produção.');
            e.preventDefault();
            return false;
        }
        
        var btn = document.getElementById('btnUseStockMalotes');
        var spinner = btn.querySelector('.spinner-border');
        if (spinner) {
            spinner.classList.remove('d-none');
        }
        btn.disabled = true;
        btn.classList.add('btn-loading');
    });

    var addCampos = ['add_quantidade', 'add_part_num', 'add_part_length', 'add_part_width', 'add_part_thick', 'add_part_qual',
                     'add_trav_num', 'add_trav_length', 'add_trav_width', 'add_trav_thick', 'add_trav_qual'];
    
    addCampos.forEach(function(campo) {
        var elemento = document.getElementById(campo);
        if (elemento) {
            elemento.addEventListener('input', atualizarPreviewAdd);
            elemento.addEventListener('change', atualizarPreviewAdd);
        }
    });
    
    atualizarPreviewAdd();
    
    var editModal = document.getElementById('editMaloteModal');
    if (editModal) {
        editModal.addEventListener('show.bs.modal', function(event) {
            var button = event.relatedTarget;
            
            document.getElementById('edit_malote_id').value = button.getAttribute('data-malote-id');
            document.getElementById('edit_quantidade').value = button.getAttribute('data-quantidade');
            document.getElementById('edit_segunda').value = button.getAttribute('data-segunda');
            document.getElementById('edit_maxsegunda').value = button.getAttribute('data-maxsegunda');
            document.getElementById('edit_peso').value = button.getAttribute('data-peso');
            document.getElementById('edit_completa').value = button.getAttribute('data-completa') || 0;
            
            document.getElementById('edit_part_num').value = button.getAttribute('data-part-num');
            document.getElementById('edit_part_length').value = button.getAttribute('data-part-length');
            document.getElementById('edit_part_width').value = button.getAttribute('data-part-width');
            document.getElementById('edit_part_thick').value = button.getAttribute('data-part-thick');
            document.getElementById('edit_part_qual').value = button.getAttribute('data-part-qual');
            
            document.getElementById('edit_trav_num').value = button.getAttribute('data-trav-num') || 0;
            document.getElementById('edit_trav_length').value = button.getAttribute('data-trav-length') || 0;
            document.getElementById('edit_trav_width').value = button.getAttribute('data-trav-width') || 0;
            document.getElementById('edit_trav_thick').value = button.getAttribute('data-trav-thick') || 0;
            document.getElementById('edit_trav_qual').value = button.getAttribute('data-trav-qual') || 0;
            
            var btn = document.getElementById('btnSaveMalote');
            hideSpinner(btn);
            
            setTimeout(function() {
                atualizarPreviewEdit();
                recalcularPesoTotalEditPreview();
            }, 100);
        });
    }
    
    var editCampos = ['edit_quantidade', 'edit_peso', 'edit_part_num', 'edit_part_length', 'edit_part_width', 'edit_part_thick', 'edit_part_qual',
                    'edit_trav_num', 'edit_trav_length', 'edit_trav_width', 'edit_trav_thick', 'edit_trav_qual'];
    
    editCampos.forEach(function(campo) {
        var elemento = document.getElementById(campo);
        if (elemento) {
            elemento.addEventListener('input', atualizarPreviewEdit);
            elemento.addEventListener('change', atualizarPreviewEdit);
        }
    });
    
    var removeModal = document.getElementById('removeMaloteModal');
    if (removeModal) {
        removeModal.addEventListener('show.bs.modal', function(event) {
            var button = event.relatedTarget;
            document.getElementById('remove_malote_id').value = button.getAttribute('data-malote-id');
            document.getElementById('remove_partsize').textContent = button.getAttribute('data-partsize');
            
            var btn = document.getElementById('btnRemoveMalote');
            hideSpinner(btn);
        });
    }
});
</script>