<?php
// Initialize the session
require_once "config.php";
checkAuth();

// Check if the nprod parameter is set
if (isset($_GET['nprod'])) {
    $nprodid = $_GET['nprod'];
} else {
    echo 'Não especificou a Nota de Produção.';
    header("refresh:2;url=index.php");
    exit;
}

// ============================================
// FUNÇÕES AUXILIARES
// ============================================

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
    
    return round($cubico_total_mm3 / 1000000000, 3);
}

function adicionarMaloteNprod($link, $nprod_id, $quantidade, $segunda, $maxsegunda, $peso, $cubico,
                              $part_num, $part_length, $part_width, $part_thick, $part_qual,
                              $trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual,
                              $strings) {
    $username = isset($_SESSION['username']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $_SESSION['username']) : 'System';
    $currentTime = date('Y-m-d H:i:s');
    
    $sql_insert = "INSERT INTO tblmalotesnprod (
                    Nprod, Qty, segunda, maxsegunda, peso, cubico,
                    Part_num, Part_length, Part_width, Part_thick, Part_qual,
                    Trav_num, Trav_length, Trav_width, Trav_thick, Trav_qual,
                    Partsize, Travsize, Mal_Partsize, Mal_Travsize, medida_part, medida_trav,
                    Estado, created_by, created_at, edited_by, edited_at
                ) VALUES (
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?,
                    1, ?, ?, ?, ?
                )";
    
    $stmt_insert = $link->prepare($sql_insert);
    if (!$stmt_insert) {
        die("Erro na preparação da query: " . $link->error);
    }
    
    $stmt_insert->bind_param("iiiiidiiiiiiiiiissssssssss", 
        $nprod_id, $quantidade, $segunda, $maxsegunda, $peso, $cubico,
        $part_num, $part_length, $part_width, $part_thick, $part_qual,
        $trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual,
        $strings['partsize'], $strings['travsize'],
        $strings['mal_partsize'], $strings['mal_travsize'],
        $strings['medida_part'], $strings['medida_trav'],
        $username, $currentTime, $username, $currentTime);
    
    if ($stmt_insert->execute()) {
        return true;
    } else {
        error_log("Erro ao adicionar malote: " . $stmt_insert->error);
        return false;
    }
    $stmt_insert->close();
}

function formatarVisualizacaoMadeira($part_num, $part_length, $part_width, $part_thick, $part_qual) {
    return "{$part_num}p {$part_length}X{$part_width}X{$part_thick}";
}

function formatarVisualizacaoTravamento($trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual) {
    if ($trav_num <= 0 || $trav_length <= 0 || $trav_width <= 0 || $trav_thick <= 0) {
        return "";
    }
    return "{$trav_num}p {$trav_length}X{$trav_width}X{$trav_thick}";
}

function updateClient($link, $new_client_id, $nprodid) {
    $link->begin_transaction();
    try {
        $stmt1 = $link->prepare("UPDATE tblnprod SET Cliente = ? WHERE NprodID = ?");
        $stmt1->bind_param("ii", $new_client_id, $nprodid);
        $stmt1->execute();
        
        $stmt2 = $link->prepare("UPDATE tblcargas SET Cliente = ? WHERE Nprod = ?");
        $stmt2->bind_param("ii", $new_client_id, $nprodid);
        $stmt2->execute();
        
        $link->commit();
        return true;
    } catch (Exception $e) {
        $link->rollback();
        return false;
    }
}

// ============================================
// PROCESSAMENTO DE FORMULÁRIOS
// ============================================
$is_editnprod_action = isset($_POST['add_malote_nprod']) || 
                       isset($_POST['update_malote_nprod']) || 
                       isset($_POST['remove_malote_nprod']);

if ($is_editnprod_action) {
    
    // Processar adição de novo malote
    if (isset($_POST['add_malote_nprod'])) {
        $nprod_id = intval($_POST['nprod_id']);
        
        $quantidade = !empty($_POST['quantidade']) ? intval($_POST['quantidade']) : 20;
        $segunda = isset($_POST['segunda']) ? intval($_POST['segunda']) : 0;
        $maxsegunda = !empty($_POST['maxsegunda']) ? intval($_POST['maxsegunda']) : 0;
        $peso = !empty($_POST['peso']) ? intval($_POST['peso']) : 0;
        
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
                'strings' => $strings,
                'cubico' => $cubico
            ];
            
            echo "<script>window.location.href = window.location.href + '&show_stock_modal=1';</script>";
            exit;
        }
        
        // Se não existem malotes em stock, adicionar normalmente
        if (adicionarMaloteNprod($link, $nprod_id, $quantidade, $segunda, $maxsegunda, $peso, $cubico, 
                                 $part_num, $part_length, $part_width, $part_thick, $part_qual,
                                 $trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual,
                                 $strings)) {
            $_SESSION['success_message'] = "Malote adicionado com sucesso!";
        } else {
            $_SESSION['error_message'] = "Erro ao adicionar malote!";
        }
        echo "<script>window.location.href = window.location.href;</script>";
        exit;
    }

    // Processar atualização de malote
    if (isset($_POST['update_malote_nprod'])) {
        $malote_id = intval($_POST['malote_id']);
        
        $quantidade = !empty($_POST['quantidade']) ? intval($_POST['quantidade']) : 20;
        $segunda = isset($_POST['segunda']) ? intval($_POST['segunda']) : 0;
        $maxsegunda = !empty($_POST['maxsegunda']) ? intval($_POST['maxsegunda']) : 0;
        $peso = !empty($_POST['peso']) ? intval($_POST['peso']) : 0;
        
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
        
        $sql_update = "UPDATE tblmalotesnprod SET 
                    Qty = ?, segunda = ?, maxsegunda = ?, peso = ?, cubico = ?,
                    Part_num = ?, Part_length = ?, Part_width = ?, Part_thick = ?, Part_qual = ?,
                    Trav_num = ?, Trav_length = ?, Trav_width = ?, Trav_thick = ?, Trav_qual = ?,
                    Partsize = ?, Travsize = ?, Mal_Partsize = ?, Mal_Travsize = ?,
                    medida_part = ?, medida_trav = ?,
                    Estado = 1, edited_by = ?, edited_at = ?
                    WHERE MaloteID = ?";
        
        $stmt_update = $link->prepare($sql_update);
        if (!$stmt_update) {
            die("Erro na preparação da query UPDATE: " . $link->error);
        }
        
        $stmt_update->bind_param("iiiidiiiiiiiiiissssssssi", 
            $quantidade, $segunda, $maxsegunda, $peso, $cubico,
            $part_num, $part_length, $part_width, $part_thick, $part_qual,
            $trav_num, $trav_length, $trav_width, $trav_thick, $trav_qual,
            $strings['partsize'], $strings['travsize'],
            $strings['mal_partsize'], $strings['mal_travsize'],
            $strings['medida_part'], $strings['medida_trav'],
            $username, $currentTime, $malote_id);
        
        if ($stmt_update->execute()) {
            $_SESSION['success_message'] = "Malote atualizado com sucesso!";
        } else {
            error_log("Erro ao atualizar malote {$malote_id}: " . $stmt_update->error);
            $_SESSION['error_message'] = "Erro ao atualizar malote!";
        }
        $stmt_update->close();
        echo "<script>window.location.href = window.location.href;</script>";
        exit;
    }

    // Processar remoção de malote
    if (isset($_POST['remove_malote_nprod'])) {
        $malote_id = intval($_POST['malote_id']);
        
        $username = isset($_SESSION['username']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $_SESSION['username']) : 'System';
        $currentTime = date('Y-m-d H:i:s');
        
        $sql_update = "UPDATE tblmalotesnprod SET Estado = 0, edited_by = ?, edited_at = ? WHERE MaloteID = ?";
        $stmt_update = $link->prepare($sql_update);
        if (!$stmt_update) {
            die("Erro na preparação da query REMOVE: " . $link->error);
        }
        $stmt_update->bind_param("ssi", $username, $currentTime, $malote_id);
        
        if ($stmt_update->execute()) {
            $_SESSION['success_message'] = "Malote removido da Nota de Produção!";
        } else {
            error_log("Erro ao remover malote {$malote_id}: " . $stmt_update->error);
            $_SESSION['error_message'] = "Erro ao remover malote!";
        }
        $stmt_update->close();
        echo "<script>window.location.href = window.location.href;</script>";
        exit;
    }
}

// ============================================
// PROCESSAR UTILIZAÇÃO DE MALOTES EM STOCK
// ============================================
if (isset($_POST['use_stock_malotes'])) {
    error_log("=== USE_STOCK_MALOTES PROCESSANDO ===");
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
                        Nprod, Qty, segunda, maxsegunda, peso, cubico,
                        Part_num, Part_length, Part_width, Part_thick, Part_qual,
                        Trav_num, Trav_length, Trav_width, Trav_thick, Trav_qual,
                        Partsize, Travsize, Mal_Partsize, Mal_Travsize, medida_part, medida_trav,
                        Estado, created_by, created_at, edited_by, edited_at
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?, ?,
                        1, ?, ?, ?, ?
                    )";
        
        $stmt_insert = $link->prepare($sql_insert);
        if (!$stmt_insert) {
            throw new Exception("Erro na preparação do INSERT: " . $link->error);
        }
        
        $stmt_insert->bind_param("iiiiidiiiiiiiiiissssssssss", 
            $nprod_id, $quantidade, $segunda, $maxsegunda, $peso, $cubico,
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
        
        error_log("Malote inserido na Nprod com sucesso!");
        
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
            window.location.href = '" . $_SERVER['PHP_SELF'] . "?nprod=$nprod_id';
        </script>";
        exit;
        
    } catch (Exception $e) {
        $link->rollback();
        error_log("ERRO: " . $e->getMessage());
        echo "<script>
            alert('Erro ao processar: " . addslashes($e->getMessage()) . "');
            window.location.href = '" . $_SERVER['PHP_SELF'] . "?nprod=$nprod_id';
        </script>";
        exit;
    }
}

// ============================================
// BUSCAR DADOS DA NOTA DE PRODUÇÃO
// ============================================
$nprod = $cliente = null;
$numNprod = null;

$sql_command = "SELECT * FROM tblnprod WHERE NprodID = ?";
$stmt = $link->prepare($sql_command);
$stmt->bind_param("i", $nprodid);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();

if ($row) {
    $nprod = $row["Nprod"];
    $clienteid = $row["Cliente"];
    $dataentrega = $row["DataEntrega"];
    $pedido = $row["Pedido"];
    $linha = $row["Linha"];
    $peso = $row["Peso"];
    $numNprod = $row["NumNprod"];
    $descarga = $row["Descarga"];
    $certificate = $row["Certificado"];
    $ht = $row["HT"];

    $sql_cliente = "SELECT * FROM tblclientes WHERE ClienteID = ?";
    $stmt_cliente = $link->prepare($sql_cliente);
    $stmt_cliente->bind_param("i", $clienteid);
    $stmt_cliente->execute();
    $result_cliente = $stmt_cliente->get_result();
    $row_cliente = $result_cliente->fetch_assoc();
    $cliente = $row_cliente["Nome"];

} else {
    echo 'Nota de produção não encontrada.';
    exit;
}

// Handle client change
if($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['change_client'])) {
    $new_client_id = isset($_POST['new_client']) ? intval($_POST['new_client']) : null;
    if($new_client_id && $new_client_id != $clienteid) {
        updateClient($link, $new_client_id, $nprodid);
        header("Location: ".$_SERVER['PHP_SELF']."?nprod=".$nprodid);
        exit;
    }
}

if (isset($_POST['terminar'])) {
    $nprodid = $_GET['nprod'];
    $username = isset($_SESSION['username']) ? $_SESSION['username'] : 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
    $new_client = isset($_POST["new_client"]) ? $_POST["new_client"] : $clienteid;
    $new_data = !empty($_POST["data"]) ? $_POST["data"] : null;
    $new_pedido = isset($_POST["pedido"]) ? $_POST["pedido"] : "";
    $linha = isset($_POST["linha"]) ? intval($_POST["linha"]) : null;
    $peso = isset($_POST["peso"]) ? floatval($_POST["peso"]) : null;
    $descarga = isset($_POST["descarga"]) ? intval($_POST["descarga"]) : null;
    $certificate = isset($_POST["certificate"]) ? intval($_POST["certificate"]) : 1;
    $ht = isset($_POST["ht"]) ? intval($_POST["ht"]) : 1;
    $numNprod = isset($_POST["num_nprod"]) ? intval($_POST["num_nprod"]) : null;
    
    $currentYear = date('Y');
    $formattedNprod = "NP {$currentYear}/{$numNprod}";
    $formattedCarga = "CRG {$currentYear}/{$numNprod}";
    
    $link->begin_transaction();
    
    try {
        $stmt = $link->prepare("UPDATE tblnprod SET 
            Cliente = ?, DataEntrega = ?, Linha = ?, Peso = ?, Descarga = ?, Pedido = ?,
            Nprod = ?, Certificado = ?, HT = ?, NumNprod = ?,
            edited_by = ?, edited_at = ? WHERE NprodID = ?");
        
        $stmt->bind_param("ssiiissiiissi", 
            $new_client, $new_data, $linha, $peso, $descarga, $new_pedido,
            $formattedNprod, $certificate, $ht, $numNprod,
            $username, $currentTime, $nprodid);
        
        if (!$stmt->execute()) {
            throw new Exception("Erro ao atualizar a Nota de Produção: " . $stmt->error);
        }
        
        $stmt_cargas = $link->prepare("UPDATE tblcargas SET 
            Cliente = ?, Carga = ?, descarga = ?, Certificado = ?, HT = ?, Pedido = ? WHERE Nprod = ?");
        
        $stmt_cargas->bind_param("ssiiisi", $new_client, $formattedCarga, $descarga, $certificate, $ht, $new_pedido, $nprodid);
        
        if (!$stmt_cargas->execute()) {
            throw new Exception("Erro ao atualizar a Carga: " . $stmt_cargas->error);
        }
        
        $link->commit();
        header("location: mainmenu.php");
        exit;
        
    } catch (Exception $e) {
        $link->rollback();
        echo $e->getMessage();
    }
}

if (isset($_POST["gravar_num_nprod"])) {
    $nprodid = $_GET['nprod'];
    $numNprod = isset($_POST["num_nprod"]) ? intval($_POST["num_nprod"]) : null;
    $currentYear = date('Y');

    $check_stmt = $link->prepare("SELECT NprodID FROM tblnprod WHERE NumNprod = ? AND YEAR(Data) = ? AND NprodID != ?");
    $check_stmt->bind_param("isi", $numNprod, $currentYear, $nprodid);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows > 0) {
        echo "<div class='alert alert-danger'>Erro: Já existe uma Nota de Produção com o número $numNprod/$currentYear</div>";
    } else {
        $formattedNprod = "NP {$currentYear}/{$numNprod}";
        $formattedCarga = "CRG {$currentYear}/{$numNprod}";

        $stmtCarga = $link->prepare("UPDATE tblcargas SET Carga = ? WHERE Nprod = ?");
        $stmtCarga->bind_param("si", $formattedCarga, $nprodid);
        $stmtCarga->execute();
        $stmtCarga->close();

        $stmtNprod = $link->prepare("UPDATE tblnprod SET NumNprod = ?, Nprod = ? WHERE NprodID = ?");
        $stmtNprod->bind_param("isi", $numNprod, $formattedNprod, $nprodid);
        $stmtNprod->execute();
        $stmtNprod->close();
        
        header("Location: ".$_SERVER['PHP_SELF']."?nprod=".$nprodid);
        exit;
    }
}

// Buscar malotes da nota de produção
$sql_malotes_nprod = "SELECT * FROM tblmalotesnprod WHERE Nprod = ? AND Estado != 0 ORDER BY MaloteID DESC";
$stmt_malotes = $link->prepare($sql_malotes_nprod);
$stmt_malotes->bind_param("i", $nprodid);
$stmt_malotes->execute();
$result_malotes = $stmt_malotes->get_result();

$malotes_array = [];
if ($result_malotes && $result_malotes->num_rows > 0) {
    while ($row_malote = $result_malotes->fetch_assoc()) {
        $malotes_array[] = $row_malote;
    }
    $result_malotes->data_seek(0);
}

// Exibir mensagens de sessão
if (isset($_SESSION['error_message'])) {
    echo "<script>alert('" . htmlspecialchars($_SESSION['error_message'], ENT_QUOTES) . "');</script>";
    unset($_SESSION['error_message']);
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <style>
        .cert-highlight { 
            background-color: #d4edda; 
            color: #155724; 
        }
        .select-highlight { 
            background-color: #d4edda; 
            color: #155724; 
            font-weight: bold; }
        .table td { vertical-align: middle; 
        }
        .btn-loading { 
            opacity: 0.7; 
            cursor: not-allowed; 
        }
        body {
            line-height: 1.2;
        }
        .container {
            padding: 0.25rem;
            max-width: 99%;
        }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>
    <div class="container">
        <div class="row" id="filtroNprod" data-nprod="<?php echo $nprodid; ?>">
            <h2>Editar Nota de Produção</h2>
            <div class="col col-lg-2 p-3">
                <label><b>N Produção</b></label>
                <?php echo $nprod;?>
            </div>
            <div class="col col-lg-2 p-3">
                <form method="post" style="margin-bottom: 1rem;">
                    <input type="hidden" name="nprod" value="<?php echo $nprod; ?>">
                    <div class="input-group">
                        <input type="text" name="num_nprod" id="num_nprod" class="form-control" value="<?php echo $numNprod; ?>" placeholder="Nº Carga">
                        <button type="submit" name="gravar_num_nprod" class="btn btn-primary">Gravar nº</button>
                    </div>
                </form>
            </div>
            <div class="col p-3">
                <label><b>Cliente: </b><a href="editarcliente.php?cliente=<?=$clienteid?>"><?php echo $cliente;?></a></label>
                <button type="button" class="btn btn-sm btn-warning ms-2" data-bs-toggle="modal" data-bs-target="#changeClientModal">
                    <i class="bi bi-pencil"></i> Alterar
                </button>
            </div>
            <div class="col p-3">
                <?php
                    $crg_stmt = $link->prepare("SELECT CargasID, Carga FROM tblcargas WHERE Nprod = ?");
                    $crg_stmt->bind_param("i", $nprodid);
                    $crg_stmt->execute();
                    $crg_result = $crg_stmt->get_result();
                    $crg_row = mysqli_fetch_assoc($crg_result);
                    $cargaid = $crg_row['CargasID'];
                    $carga = $crg_row['Carga'];
                    if ($crg_result->num_rows > 0) {
                        echo '<label><b>Carga associada: </b><a href="editarcarga.php?carga=' . htmlspecialchars($cargaid ?? 'N/A') . '">' . htmlspecialchars($carga ?? 'N/A') . '</a></label>';
                    }
                ?>
            </div>
        
            <form id="form-edicao" method="post">
                <input type="hidden" name="num_nprod" id="hidden_num_nprod" value="<?php echo $numNprod; ?>">
                <div class="row row-cols-15">
                    <div class="col col-lg-2 p-2">
                        <label><b>Data de entrega:</b></label>
                        <input type="date" name="data" class="form-control" value="<?php echo $dataentrega; ?>" />
                    </div>
                    <div class="col col-lg-2 p-2">
                        <label><b>Pedido:</b></label>
                        <input type="text" name="pedido" class="form-control" value="<?php echo $pedido; ?>" />
                    </div>
                    <div class="col col-lg-4 p-2">
                        <label><b>Local de Descarga</b></label>
                        <select name="descarga" class="form-control">
                            <?php
                            $sql_descarga = "SELECT * FROM tbldescargas WHERE Cliente = ? AND Estado = '1'";
                            $stmt_descarga = $link->prepare($sql_descarga);
                            $stmt_descarga->bind_param("i", $clienteid);
                            $stmt_descarga->execute();
                            $result_descarga = $stmt_descarga->get_result();

                            if ($result_descarga->num_rows > 0) {
                                while ($row_descarga = $result_descarga->fetch_assoc()) {
                                    $selected = ($row_descarga['DescargasID'] == $descarga) ? 'selected' : '';
                                    echo "<option value='" . htmlspecialchars($row_descarga['DescargasID']) . "' $selected>" . 
                                        htmlspecialchars($row_descarga['Local']) . "</option>";
                                }
                            } else {
                                echo "<option value='' disabled>Sem locais definidos</option>";
                            }
                            $stmt_descarga->close();
                            ?>
                        </select>
                    </div>
                    <div class="col col-lg-2 p-2">
                        <label><b>Certificação</b></label>
                        <select name="certificate" class="form-control" id="certificateSelect" onchange="changeCertColor(this)">
                            <?php
                            $estado = 1;
                            $stmt_cert = $link->prepare("SELECT * FROM tblcertificacao WHERE Estado = ?");
                            $stmt_cert->bind_param("i", $estado);
                            $stmt_cert->execute();
                            $result_cert = $stmt_cert->get_result();

                            if ($result_cert->num_rows > 0) {
                                while ($row_cert = $result_cert->fetch_assoc()) {
                                    $selected = ($row_cert['CertID'] == $certificate) ? 'selected' : '';
                                    $colorClass = ($row_cert['CertID'] > 1) ? 'cert-highlight' : '';
                                    echo "<option value='" . htmlspecialchars($row_cert['CertID']) . "' $selected class='$colorClass'>" . htmlspecialchars($row_cert['Tipo']) . "</option>";
                                }
                            } else {
                                echo "<option value='' disabled>Sem locais definidos</option>";
                            }
                            $stmt_cert->close();
                            ?>
                        </select>
                    </div>
                    <div class="col col-lg-2 p-2">
                        <label><b>Tratamento HT?</b></label>
                        <select name="ht" class="form-control">
                            <option value="0" <?php if ($ht == 0) echo "selected"; ?>>Não</option>
                            <option value="1" <?php if ($ht == 1) echo "selected"; ?>>Sim</option>
                        </select>
                    </div>
                </div>
            </form>
        </div>

        <!-- INCLUDE madeiracliente.php -->
        <div class="row p-2">
            <div class="col col-lg-4">
                <?php include "madeiracliente.php"; ?>
            </div>
            <div class="col col-lg-8">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Malotes na Nota de Produção</h5>
                    <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#addMaloteModal">
                        <i class="bi bi-plus-circle"></i> Adicionar Medida
                    </button>
                </div>
                <div class="card-body">
                    <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                        <table class="table table-striped table-hover table-bordered table-sm">
                            <thead style="position: sticky; top: 0; background: var(--superficie); z-index: 1;">
                                <tr>
                                    <th>Ações</th>
                                    <th>Quant.</th>
                                    <th>2ª?</th>
                                    <th>Max 2ª</th>
                                    <th>Madeira</th>
                                    <th>Travamentos</th>
                                    <th>Peso (kg)</th>
                                    <th>Cúbico (m³)</th>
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
                                            </td>
                                            <td><?php echo number_format($row_malote['Qty'], 0, ',', '.'); ?></td>
                                            <td><?php echo $row_malote['segunda'] ? 'Sim' : 'Não'; ?></td>
                                            <td><?php echo $row_malote['maxsegunda']; ?></td>
                                            <td><?php echo formatarVisualizacaoMadeira($row_malote['Part_num'], $row_malote['Part_length'], $row_malote['Part_width'], $row_malote['Part_thick'], $row_malote['Part_qual']); ?></td>
                                            <td><?php echo formatarVisualizacaoTravamento($row_malote['Trav_num'], $row_malote['Trav_length'], $row_malote['Trav_width'], $row_malote['Trav_thick'], $row_malote['Trav_qual']); ?></td>
                                            <td><?php echo number_format($row_malote['peso'], 0, ',', '.'); ?></td>
                                            <td><?php echo number_format($cubico_m3, 3, ',', '.'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="text-center">Nenhum malote adicionado a esta Nota de Produção</td>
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
                                </tr>
                            </tfoot>
                            <?php endif; ?>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- BOTÃO CONCLUIR -->
        <form method="post">
            <div class="col mt-3">
                <input type="submit" class="btn btn-secondary" value="Imprimir" onClick="window.open('nprodreport.php?nprod=<?php echo $nprodid?>')"/>
                <button type="button" class="btn btn-primary" id="btn-submit" name="terminar">Concluir a edição</button>
            </div>
        </form>
        <script src="js/app.js"></script>
    </div>

    <!-- ============================================ -->
    <!-- MODAIS -->
    <!-- ============================================ -->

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

    <!-- Modal para Adicionar Malote -->
    <div class="modal fade" id="addMaloteModal" tabindex="-1" aria-labelledby="addMaloteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="post" id="addMaloteForm">
                    <div class="modal-header py-2">
                        <h5 class="modal-title" id="addMaloteModalLabel">Adicionar Malote</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body py-2">
                        <input type="hidden" name="add_malote_nprod" value="1">
                        <input type="hidden" name="nprod_id" value="<?php echo $nprodid; ?>">
                        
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
                                    <span class="fw-bold">Travamentos:</span> <span id="add_preview_travsize">---</span>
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
                                    <span class="fw-bold">Travamentos:</span> <span id="edit_preview_travsize">---</span>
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

    <!-- Modal para Alterar Cliente -->
    <div class="modal fade" id="changeClientModal" tabindex="-1" aria-labelledby="changeClientModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="changeClientModalLabel">Alterar Cliente</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <input type="text" id="clientSearch" class="form-control" placeholder="Pesquisar cliente...">
                    </div>
                    <div id="clientResults" style="max-height: 400px; overflow-y: auto;">
                        <div class="p-3 text-muted text-center">
                            <div class="spinner-border spinner-border-sm" role="status"></div>
                            A carregar clientes...
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Formulário oculto para submeter a alteração de cliente -->
    <form id="changeClientForm" method="post" style="display: none;">
        <input type="hidden" name="change_client" value="1">
        <input type="hidden" name="new_client" id="newClientId">
    </form>

    <!-- ============================================ -->
    <!-- SCRIPTS -->
    <!-- ============================================ -->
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
            var part_num = document.getElementById('add_part_num').value || 0;
            var part_length = document.getElementById('add_part_length').value || 0;
            var part_width = document.getElementById('add_part_width').value || 0;
            var part_thick = document.getElementById('add_part_thick').value || 0;
            var part_qual = document.getElementById('add_part_qual').value;
            var trav_num = document.getElementById('add_trav_num').value || 0;
            var trav_length = document.getElementById('add_trav_length').value || 0;
            var trav_width = document.getElementById('add_trav_width').value || 0;
            var trav_thick = document.getElementById('add_trav_thick').value || 0;
            var trav_qual = document.getElementById('add_trav_qual').value;
            
            var previewPartsize;
            if (part_qual == '1') {
                previewPartsize = part_num + 'p ' + part_length + 'X' + part_width + 'X' + part_thick;
            } else {
                previewPartsize = part_num + 'p ' + part_length + 'X' + part_width + 'X' + part_thick + ' ' + part_qual + 'ª';
            }
            
            var previewTravsize = '';
            if (trav_num > 0 && trav_length > 0 && trav_width > 0 && trav_thick > 0) {
                if (trav_qual == '1') {
                    previewTravsize = trav_num + 'p ' + trav_length + 'X' + trav_width + 'X' + trav_thick;
                } else if (trav_qual == '2') {
                    previewTravsize = trav_num + 'p ' + trav_length + 'X' + trav_width + 'X' + trav_thick + ' ' + trav_qual + 'ª';
                }
            }
            
            document.getElementById('add_preview_partsize').innerHTML = previewPartsize;
            document.getElementById('add_preview_travsize').innerHTML = previewTravsize || '<em>(sem travamentos)</em>';
            recalcularCubicoAddPreview();
            recalcularPesoTotalEditPreview();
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
            var part_num = document.getElementById('edit_part_num').value || 0;
            var part_length = document.getElementById('edit_part_length').value || 0;
            var part_width = document.getElementById('edit_part_width').value || 0;
            var part_thick = document.getElementById('edit_part_thick').value || 0;
            var part_qual = document.getElementById('edit_part_qual').value;
            var trav_num = document.getElementById('edit_trav_num').value || 0;
            var trav_length = document.getElementById('edit_trav_length').value || 0;
            var trav_width = document.getElementById('edit_trav_width').value || 0;
            var trav_thick = document.getElementById('edit_trav_thick').value || 0;
            var trav_qual = document.getElementById('edit_trav_qual').value;
            
            var previewPartsize;
            if (part_qual == '1') {
                previewPartsize = part_num + 'p ' + part_length + 'X' + part_width + 'X' + part_thick;
            } else {
                previewPartsize = part_num + 'p ' + part_length + 'X' + part_width + 'X' + part_thick + ' ' + part_qual + 'ª';
            }
            
            var previewTravsize = '';
            if (trav_num > 0 && trav_length > 0 && trav_width > 0 && trav_thick > 0) {
                if (trav_qual == '1') {
                    previewTravsize = trav_num + 'p ' + trav_length + 'X' + trav_width + 'X' + trav_thick;
                } else if (trav_qual == '2') {
                    previewTravsize = trav_num + 'p ' + trav_length + 'X' + trav_width + 'X' + trav_thick + ' ' + trav_qual + 'ª';
                }
            }
            
            document.getElementById('edit_preview_partsize').innerHTML = previewPartsize;
            document.getElementById('edit_preview_travsize').innerHTML = previewTravsize || '<em>(sem travamentos)</em>';
            recalcularCubicoEditPreview();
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
                    
                    atualizarPreviewEdit();
                    recalcularPesoTotalEditPreview();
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

            // MODAL DE STOCK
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
                        html1a += '<td><?php echo $malote['Passaporte'] ?: ''; ?></td>';
                        html1a += '<td><?php echo addslashes($malote['Partsize']); ?></td>';
                        html1a += '<td><?php echo $malote['Travsize'] ?: ''; ?></td>';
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
                        html2a += '<td><?php echo $malote['Passaporte'] ?: ''; ?></td>';
                        html2a += '<td><?php echo addslashes($malote['Partsize']); ?></td>';
                        html2a += '<td><?php echo $malote['Travsize'] ?: ''; ?></td>';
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
        });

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

        document.getElementById('btn-submit').addEventListener('click', function () {
            document.getElementById('hidden_num_nprod').value = document.getElementById('num_nprod').value;
            
            const hiddenInput = document.createElement('input');
            hiddenInput.type = 'hidden';
            hiddenInput.name = 'terminar';
            hiddenInput.value = 'true';

            const form = document.getElementById('form-edicao');
            form.appendChild(hiddenInput);
            form.submit();
        });

        document.getElementById('num_nprod').addEventListener('change', function() {
            document.getElementById('hidden_num_nprod').value = this.value;
        });

        $(document).ready(function() {
            $('#changeClientModal').on('input', '#clientSearch', function() {
                const searchTerm = $(this).val();
                const $clientResults = $('#changeClientModal #clientResults');
                
                if (searchTerm.length > 2) {
                    $clientResults.html('<div class="p-3 text-center"><div class="spinner-border spinner-border-sm" role="status"></div> A pesquisar...</div>');
                    
                    $.ajax({
                        url: 'ajax_search_clients.php',
                        type: 'GET',
                        data: { term: searchTerm },
                        success: function(data) {
                            $clientResults.html(data);
                        },
                        error: function() {
                            $clientResults.html('<div class="p-3 text-danger">Erro ao carregar clientes</div>');
                        }
                    });
                } else if (searchTerm.length === 0) {
                    loadRecentClients();
                }
            });

            $('#changeClientModal').on('show.bs.modal', function() {
                loadRecentClients();
            });
            
            function loadRecentClients() {
                const $clientResults = $('#changeClientModal #clientResults');
                $clientResults.html('<div class="p-3 text-center"><div class="spinner-border spinner-border-sm" role="status"></div> A carregar...</div>');
                
                $.ajax({
                    url: 'ajax_recent_clients.php',
                    type: 'GET',
                    success: function(data) {
                        $clientResults.html(data);
                    },
                    error: function() {
                        $clientResults.html('<div class="p-3 text-danger">Erro ao carregar clientes recentes</div>');
                    }
                });
            }
        });

        function selectClient(clientId, clientName) {
            document.getElementById('newClientId').value = clientId;
            $('#changeClientModal').modal('hide');
            document.getElementById('changeClientForm').submit();
        }

        function changeCertColor(selectElement) {
            selectElement.classList.remove('select-highlight');
            if (selectElement.value > 1) {
                selectElement.classList.add('select-highlight');
            }
            Array.from(selectElement.options).forEach(option => {
                option.classList.remove('cert-highlight');
                if (option.value == selectElement.value && option.value > 1) {
                    option.classList.add('cert-highlight');
                }
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            const certSelect = document.getElementById('certificateSelect');
            if (certSelect && certSelect.value > 1) {
                certSelect.classList.add('select-highlight');
            }
        });
    </script>
</body>
</html>