<?php
require_once "config.php";
checkAuth();

if ($_SERVER["REQUEST_METHOD"] === "POST" && !empty($_POST["malotes_ids"])) {
    $malotes_ids = explode(",", $_POST["malotes_ids"]);
    $placeholders = implode(",", array_fill(0, count($malotes_ids), "?"));
    
    $params = [];
    $types = "";

    // Verifica e valida os campos
    $campos = [];

    // Função auxiliar para sanitização (substitui FILTER_SANITIZE_STRING)
    function sanitizeString($input) {
        return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
    }

    // Estado (Dropdown)
    $estado_anterior = null;
    $novo_estado = null;
    
    if (!empty($_POST["estado"])) {
        $novo_estado = filter_var($_POST["estado"], FILTER_VALIDATE_INT);
        if ($novo_estado === false || $novo_estado < 0) {
            $_SESSION["error"] = "Estado inválido.";
            header("location: editarmalote.php");
            exit;
        }
        
        // Busca o estado atual dos malotes selecionados para comparação
        // Isso é necessário para saber se o estado realmente mudou
        $placeholders_estado = implode(",", array_fill(0, count($malotes_ids), "?"));
        $query_estado = "SELECT id, Estado FROM tblmalotes WHERE id IN ($placeholders_estado)";
        $stmt_estado = $link->prepare($query_estado);
        
        if ($stmt_estado) {
            $stmt_estado->bind_param(str_repeat("i", count($malotes_ids)), ...$malotes_ids);
            $stmt_estado->execute();
            $result_estado = $stmt_estado->get_result();
            
            // Verifica se todos os malotes têm o mesmo estado atual
            $estados_atuais = [];
            while ($row = $result_estado->fetch_assoc()) {
                $estados_atuais[$row['id']] = $row['Estado'];
            }
            $stmt_estado->close();
            
            // Se todos os malotes têm o mesmo estado, podemos usar para comparação
            if (!empty($estados_atuais)) {
                $primeiro_estado = reset($estados_atuais);
                $todos_iguais = true;
                foreach ($estados_atuais as $estado) {
                    if ($estado != $primeiro_estado) {
                        $todos_iguais = false;
                        break;
                    }
                }
                if ($todos_iguais) {
                    $estado_anterior = $primeiro_estado;
                }
            }
        }
        
        $campos[] = "Estado = ?";
        $params[] = $novo_estado;
        $types .= "i";
    }

    // Gerenciamento do shipped_at baseado no estado
    if ($novo_estado !== null) {
        // Se estado = 0, coloca a data atual em shipped_at
        if ($novo_estado == 0) {
            // Verifica se o estado realmente mudou para 0 (para não atualizar desnecessariamente)
            if ($estado_anterior !== 0) {
                $shipped_at = date("Y-m-d H:i:s");
                $campos[] = "shipped_at = ?";
                $params[] = $shipped_at;
                $types .= "s";
            }
        }
        // Se estado entre 3 e 7, shipped_at deve ser NULL
        elseif ($novo_estado >= 3 && $novo_estado <= 7) {
            // Verifica se o estado realmente mudou para um valor entre 3 e 7
            if ($estado_anterior === null || ($estado_anterior < 3 || $estado_anterior > 7)) {
                $campos[] = "shipped_at = NULL";
                // Não adiciona parâmetro para NULL
            }
        }
    }

    // Observações (Texto)
    if (!empty($_POST["obs"])) {
        $obs = sanitizeString($_POST["obs"]);
        $campos[] = "Obs = ?";
        $params[] = $obs;
        $types .= "s";
    }

    // Campos das Peças
    if (!empty($_POST["part_qual"])) {
        $part_qual = filter_var($_POST["part_qual"], FILTER_VALIDATE_INT);
        if ($part_qual === false || $part_qual < 0) {
            $_SESSION["error"] = "Qualidade da peça inválida.";
            header("location: editarmalote.php");
            exit;
        }
        $campos[] = "Part_qual = ?";
        $params[] = $part_qual;
        $types .= "i";
    }
    
    if (!empty($_POST["part_num"])) {
        $part_num = filter_var($_POST["part_num"], FILTER_VALIDATE_INT);
        if ($part_num === false || $part_num < 0) {
            $_SESSION["error"] = "Número da peça inválido.";
            header("location: editarmalote.php");
            exit;
        }
        $campos[] = "Part_num = ?";
        $params[] = $part_num;
        $types .= "i";
    }
    
    if (!empty($_POST["part_length"])) {
        $part_length = filter_var($_POST["part_length"], FILTER_VALIDATE_INT);
        if ($part_length === false || $part_length < 0) {
            $_SESSION["error"] = "Comprimento da peça inválido.";
            header("location: editarmalote.php");
            exit;
        }
        $campos[] = "Part_length = ?";
        $params[] = $part_length;
        $types .= "i";
    }
    
    if (!empty($_POST["part_width"])) {
        $part_width = filter_var($_POST["part_width"], FILTER_VALIDATE_INT);
        if ($part_width === false || $part_width < 0) {
            $_SESSION["error"] = "Largura da peça inválida.";
            header("location: editarmalote.php");
            exit;
        }
        $campos[] = "Part_width = ?";
        $params[] = $part_width;
        $types .= "i";
    }
    
    if (!empty($_POST["part_thick"])) {
        $part_thick = filter_var($_POST["part_thick"], FILTER_VALIDATE_INT);
        if ($part_thick === false || $part_thick < 0) {
            $_SESSION["error"] = "Espessura da peça inválida.";
            header("location: editarmalote.php");
            exit;
        }
        $campos[] = "Part_thick = ?";
        $params[] = $part_thick;
        $types .= "i";
    }

    // Campos dos Travamentos
    if (!empty($_POST["trav_qual"])) {
        $trav_qual = filter_var($_POST["trav_qual"], FILTER_VALIDATE_INT);
        if ($trav_qual === false || $trav_qual < 0) {
            $_SESSION["error"] = "Qualidade do travamento inválida.";
            header("location: editarmalote.php");
            exit;
        }
        $campos[] = "Trav_qual = ?";
        $params[] = $trav_qual;
        $types .= "i";
    }
    
    if (!empty($_POST["trav_num"])) {
        $trav_num = filter_var($_POST["trav_num"], FILTER_VALIDATE_INT);
        if ($trav_num === false || $trav_num < 0) {
            $_SESSION["error"] = "Número do travamento inválido.";
            header("location: editarmalote.php");
            exit;
        }
        $campos[] = "Trav_num = ?";
        $params[] = $trav_num;
        $types .= "i";
    }
    
    if (!empty($_POST["trav_length"])) {
        $trav_length = filter_var($_POST["trav_length"], FILTER_VALIDATE_INT);
        if ($trav_length === false || $trav_length < 0) {
            $_SESSION["error"] = "Comprimento do travamento inválido.";
            header("location: editarmalote.php");
            exit;
        }
        $campos[] = "Trav_length = ?";
        $params[] = $trav_length;
        $types .= "i";
    }
    
    if (!empty($_POST["trav_width"])) {
        $trav_width = filter_var($_POST["trav_width"], FILTER_VALIDATE_INT);
        if ($trav_width === false || $trav_width < 0) {
            $_SESSION["error"] = "Largura do travamento inválida.";
            header("location: editarmalote.php");
            exit;
        }
        $campos[] = "Trav_width = ?";
        $params[] = $trav_width;
        $types .= "i";
    }
    
    if (!empty($_POST["trav_thick"])) {
        $trav_thick = filter_var($_POST["trav_thick"], FILTER_VALIDATE_INT);
        if ($trav_thick === false || $trav_thick < 0) {
            $_SESSION["error"] = "Espessura do travamento inválida.";
            header("location: editarmalote.php");
            exit;
        }
        $campos[] = "Trav_thick = ?";
        $params[] = $trav_thick;
        $types .= "i";
    }

    // Campos concatenados - Peças
    // Verifica se pelo menos um dos campos relacionados à peça está preenchido
    $has_part_data = !empty($_POST["part_num"]) || !empty($_POST["part_length"]) || 
                     !empty($_POST["part_width"]) || !empty($_POST["part_thick"]) || 
                     !empty($_POST["part_qual"]);
    
    if ($has_part_data) {
        // Valores padrão para campos vazios
        $part_num = !empty($_POST["part_num"]) ? $_POST["part_num"] : "";
        $part_length = !empty($_POST["part_length"]) ? $_POST["part_length"] : "";
        $part_width = !empty($_POST["part_width"]) ? $_POST["part_width"] : "";
        $part_thick = !empty($_POST["part_thick"]) ? $_POST["part_thick"] : "";
        $part_qual = !empty($_POST["part_qual"]) ? $_POST["part_qual"] : "";
        
        $partsize = $part_num . " " . $part_length . "X" . $part_width . "X" . $part_thick . " " . $part_qual . "ª";
        $campos[] = "Partsize = ?";
        $params[] = $partsize;
        $types .= "s";

        $mal_partsize = $part_length . "X" . $part_width . "X" . $part_thick . " " . $part_qual . "ª";
        $campos[] = "Mal_Partsize = ?";
        $params[] = $mal_partsize;
        $types .= "s";

        $medida_part = $part_length . "X" . $part_width . "X" . $part_thick;
        $campos[] = "medida_part = ?";
        $params[] = $medida_part;
        $types .= "s";
    }

    // Campos concatenados - Travamentos
    $has_trav_data = !empty($_POST["trav_num"]) || !empty($_POST["trav_length"]) || 
                     !empty($_POST["trav_width"]) || !empty($_POST["trav_thick"]) || 
                     !empty($_POST["trav_qual"]);
    
    if ($has_trav_data) {
        // Valores padrão para campos vazios
        $trav_num = !empty($_POST["trav_num"]) ? $_POST["trav_num"] : "";
        $trav_length = !empty($_POST["trav_length"]) ? $_POST["trav_length"] : "";
        $trav_width = !empty($_POST["trav_width"]) ? $_POST["trav_width"] : "";
        $trav_thick = !empty($_POST["trav_thick"]) ? $_POST["trav_thick"] : "";
        $trav_qual = !empty($_POST["trav_qual"]) ? $_POST["trav_qual"] : "";
        
        $travsize = $trav_num . " " . $trav_length . "X" . $trav_width . "X" . $trav_thick . " " . $trav_qual . "ª";
        $campos[] = "Travsize = ?";
        $params[] = $travsize;
        $types .= "s";

        $mal_travsize = $trav_length . "X" . $trav_width . "X" . $trav_thick . " " . $trav_qual . "ª";
        $campos[] = "Mal_Travsize = ?";
        $params[] = $mal_travsize;
        $types .= "s";

        $medida_trav = $trav_length . "X" . $trav_width . "X" . $trav_thick;
        $campos[] = "medida_trav = ?";
        $params[] = $medida_trav;
        $types .= "s";
    }

    // Campo edited_by (username do usuário logado)
    if (isset($_SESSION["username"])) {
        $edited_by = $_SESSION["username"];
        $campos[] = "edited_by = ?";
        $params[] = $edited_by;
        $types .= "s";
    } else {
        $_SESSION["error"] = "Usuário não autenticado.";
        header("location: editarmalote.php");
        exit;
    }

    // Campo edited_at (data e hora atual)
    $edited_at = date("Y-m-d H:i:s");
    $campos[] = "edited_at = ?";
    $params[] = $edited_at;
    $types .= "s";

    if (empty($campos)) {
        $_SESSION["error"] = "Nenhuma alteração foi enviada.";
        header("location: editarmalote.php");
        exit;
    }

    // Monta a query de atualização
    $query = "UPDATE tblmalotes SET " . implode(", ", $campos) . " WHERE id IN ($placeholders)";
    $stmt = $link->prepare($query);

    if ($stmt) {
        // Adiciona os tipos dos IDs dos malotes
        $types .= str_repeat("i", count($malotes_ids));

        // Adiciona os IDs dos malotes aos parâmetros
        $params = array_merge($params, $malotes_ids);

        // Verifica se o número de tipos corresponde ao número de parâmetros
        if (strlen($types) !== count($params)) {
            $_SESSION["error"] = "Erro: Número de tipos e parâmetros não correspondem.";
            header("location: editarmalote.php");
            exit;
        }

        // Executa a query
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                $_SESSION["success"] = $stmt->affected_rows . " malotes atualizados com sucesso!";
            } else {
                $_SESSION["info"] = "Nenhum malote foi atualizado (os dados já estavam atualizados).";
            }
        } else {
            $_SESSION["error"] = "Erro ao executar atualização: " . $stmt->error;
        }

        $stmt->close();
    } else {
        $_SESSION["error"] = "Erro na preparação da query: " . $link->error;
    }
}

header("location: editarmalote.php");
exit;