<?php
require_once "config.php";
checkAuth();

// Ativar exibição de erros para debug
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ============================================
// ADICIONAR FICHEIRO AO LOTE
// ============================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['adicionar_ficheiro'])) {
    $loteid = intval($_POST['loteid']);
    $tipo_ficheiro = trim($_POST['tipo_ficheiro'] ?? '');
    $descricao = trim($_POST['descricao_ficheiro'] ?? '');
    
    if (empty($tipo_ficheiro)) {
        $_SESSION['erro'] = "Selecione o tipo de ficheiro.";
        header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
        exit;
    }
    
    if (!isset($_FILES['ficheiro']) || $_FILES['ficheiro']['error'] === UPLOAD_ERR_NO_FILE) {
        $_SESSION['erro'] = "Selecione um ficheiro para fazer upload.";
        header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
        exit;
    }
    
    $file = $_FILES['ficheiro'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['erro'] = "Erro no upload do ficheiro: " . $file['error'];
        header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
        exit;
    }
    
    // Validar extensão
    $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'csv', 'xlsx', 'xls', 'doc', 'docx'];
    $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($file_extension, $allowed_extensions)) {
        $_SESSION['erro'] = "Tipo de ficheiro não permitido. Extensões permitidas: " . implode(', ', $allowed_extensions);
        header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
        exit;
    }
    
    // Criar diretório se não existir
    $upload_dir = 'uploads/lotes/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    // Gerar nome único para o ficheiro
    $filename = 'lote_' . $loteid . '_' . $tipo_ficheiro . '_' . time() . '.' . $file_extension;
    $destination = $upload_dir . $filename;
    
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        $_SESSION['erro'] = "Erro ao mover o ficheiro para o servidor.";
        header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
        exit;
    }
    
    // Inserir na base de dados
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
    
    $sql = "INSERT INTO tbllote_ficheiros (LoteID, TipoFicheiro, NomeFicheiro, CaminhoFicheiro, Tamanho, Extensao, Descricao, Status, UploadedBy, UploadedAt) 
            VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)";
    $stmt = mysqli_prepare($link, $sql);
    $tamanho = $file['size'];
    mysqli_stmt_bind_param($stmt, "isssissis", $loteid, $tipo_ficheiro, $file['name'], $destination, $tamanho, $file_extension, $descricao, $username, $currentTime);
    
    if (mysqli_stmt_execute($stmt)) {
        $_SESSION['mensagem'] = "Ficheiro adicionado com sucesso!";
    } else {
        $_SESSION['erro'] = "Erro ao registar ficheiro na base de dados.";
        // Remover o ficheiro se falhar
        if (file_exists($destination)) unlink($destination);
    }
    mysqli_stmt_close($stmt);
    
    header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
    exit;
}

// ============================================
// DESATIVAR FICHEIRO DO LOTE (em vez de DELETE)
// ============================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['desativar_ficheiro'])) {
    $ficheiroid = intval($_POST['ficheiroid']);
    $loteid = intval($_POST['loteid']);
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
    
    // Desativar o ficheiro (não remover fisicamente)
    $sql = "UPDATE tbllote_ficheiros 
            SET Status = 0, 
                DeactivatedBy = ?, 
                DeactivatedAt = ?, 
                EditedBy = ?, 
                EditedAt = ? 
            WHERE FicheiroID = ? AND LoteID = ?";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_bind_param($stmt, "ssssii", $username, $currentTime, $username, $currentTime, $ficheiroid, $loteid);
    
    if (mysqli_stmt_execute($stmt)) {
        $_SESSION['mensagem'] = "Ficheiro desativado com sucesso!";
    } else {
        $_SESSION['erro'] = "Erro ao desativar ficheiro.";
    }
    mysqli_stmt_close($stmt);
    
    header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
    exit;
}

// ============================================
// REATIVAR FICHEIRO DO LOTE
// ============================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['reativar_ficheiro'])) {
    $ficheiroid = intval($_POST['ficheiroid']);
    $loteid = intval($_POST['loteid']);
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
    
    // Reativar o ficheiro
    $sql = "UPDATE tbllote_ficheiros 
            SET Status = 1, 
                DeactivatedBy = NULL, 
                DeactivatedAt = NULL,
                EditedBy = ?, 
                EditedAt = ? 
            WHERE FicheiroID = ? AND LoteID = ?";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_bind_param($stmt, "ssii", $username, $currentTime, $ficheiroid, $loteid);
    
    if (mysqli_stmt_execute($stmt)) {
        $_SESSION['mensagem'] = "Ficheiro reativado com sucesso!";
    } else {
        $_SESSION['erro'] = "Erro ao reativar ficheiro.";
    }
    mysqli_stmt_close($stmt);
    
    header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
    exit;
}

// ============================================
// REMOVER FICHEIRO FISICAMENTE (apenas para administradores)
// ============================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['remover_ficheiro_fisico'])) {
    // Verificar se o utilizador é administrador
    // Adapte esta verificação conforme a sua lógica de permissões
    $is_admin = $_SESSION['role'] ?? 'user';
    if ($is_admin !== 'admin') {
        $_SESSION['erro'] = "Apenas administradores podem remover ficheiros fisicamente.";
        header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
        exit;
    }
    
    $ficheiroid = intval($_POST['ficheiroid']);
    $loteid = intval($_POST['loteid']);
    
    // Buscar caminho do ficheiro
    $sql = "SELECT CaminhoFicheiro FROM tbllote_ficheiros WHERE FicheiroID = ? AND LoteID = ?";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_bind_param($stmt, "ii", $ficheiroid, $loteid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    if ($row && !empty($row['CaminhoFicheiro'])) {
        // Remover ficheiro do servidor
        if (file_exists($row['CaminhoFicheiro'])) {
            unlink($row['CaminhoFicheiro']);
        }
        
        // Remover da base de dados (apenas se for administrador)
        $sql = "DELETE FROM tbllote_ficheiros WHERE FicheiroID = ? AND LoteID = ?";
        $stmt = mysqli_prepare($link, $sql);
        mysqli_stmt_bind_param($stmt, "ii", $ficheiroid, $loteid);
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['mensagem'] = "Ficheiro removido fisicamente com sucesso!";
        }
        mysqli_stmt_close($stmt);
    }
    
    header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
    exit;
}

// ============================================
// ATUALIZAR DESCRIÇÃO DO FICHEIRO
// ============================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['atualizar_descricao'])) {
    $ficheiroid = intval($_POST['ficheiroid']);
    $loteid = intval($_POST['loteid']);
    $descricao = trim($_POST['descricao'] ?? '');
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');
    
    $sql = "UPDATE tbllote_ficheiros 
            SET Descricao = ?, 
                EditedBy = ?, 
                EditedAt = ? 
            WHERE FicheiroID = ? AND LoteID = ?";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_bind_param($stmt, "sssii", $descricao, $username, $currentTime, $ficheiroid, $loteid);
    
    if (mysqli_stmt_execute($stmt)) {
        $_SESSION['mensagem'] = "Descrição atualizada com sucesso!";
    } else {
        $_SESSION['erro'] = "Erro ao atualizar descrição.";
    }
    mysqli_stmt_close($stmt);
    
    header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
    exit;
}

// ============================================
// CRIAR NOVO LOTE
// ============================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['criarlote'])) {
    $lote = trim($_POST['lote'] ?? '');
    $estufa = trim($_POST['estufa'] ?? '');
    $data = trim($_POST['data'] ?? '');

    $lote_err = $estufa_err = $data_err = "";
    if (empty($lote))   $lote_err = "Introduza o número de lote.";
    if (empty($estufa)) $estufa_err = "Escolha a estufa.";
    if (empty($data))   $data_err = "Introduza a data.";

    if (empty($lote_err) && empty($estufa_err) && empty($data_err)) {
        $username = $_SESSION['username'] ?? 'Unknown User';
        $currentTime = date('Y-m-d H:i:s');
        $estadoLote = 1;

        $sql = "INSERT INTO tbllotes (Lote, Estufa, Data, estado, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($link, $sql);
        mysqli_stmt_bind_param($stmt, "iisiss", $lote, $estufa, $data, $estadoLote, $username, $currentTime);

        if (mysqli_stmt_execute($stmt)) {
            $novoLoteId = mysqli_insert_id($link);
            mysqli_stmt_close($stmt);
            $_SESSION['mensagem'] = "Lote criado com sucesso!";
            header("Location: editarlote.php?openlote=" . $novoLoteId);
            exit;
        }

        mysqli_stmt_close($stmt);
        $_SESSION['erro'] = "Erro ao criar lote. Tente novamente.";
    } else {
        $_SESSION['criarlote_erros'] = [
            'lote_err' => $lote_err,
            'estufa_err' => $estufa_err,
            'data_err' => $data_err,
        ];
        $_SESSION['criarlote_valores'] = [
            'lote' => $lote,
            'estufa' => $estufa,
            'data' => $data,
        ];
    }

    header("Location: editarlote.php?showcriarlote=1");
    exit;
}

// ============================================
// ATUALIZAR INFORMAÇÕES DO LOTE
// ============================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['atualizarlote'])) {
    $loteid = intval($_POST['loteid']);
    $lote = $_POST['lote'];
    $estufa = $_POST['estufa'];
    $data = $_POST['data'];
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');

    $sql = "UPDATE tbllotes SET Lote = ?, Estufa = ?, Data = ?, edited_by = ?, edited_at = ? WHERE LoteID = ?";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_bind_param($stmt, "iisssi", $lote, $estufa, $data, $username, $currentTime, $loteid);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $_SESSION['mensagem'] = "Lote atualizado com sucesso!";
    header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
    exit;
}

// ============================================
// ADICIONAR MALOTES AO LOTE (COM VERIFICAÇÃO DE BLOQUEIO)
// ============================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['addtolote'])) {
    $loteid = intval($_POST['loteid']);
    
    // Verificar se o lote está bloqueado
    if (isLoteBloqueado($link, $loteid)) {
        $_SESSION['erro'] = "Este lote está bloqueado porque todos os malotes já têm passaporte atribuído. Não é possível adicionar mais malotes.";
        header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
        exit;
    }
    
    $adicionados = 0;

    foreach ($_POST as $key => $value) {
        if (strpos($key, 'quantidade_') === 0) {
            $username = $_SESSION['username'] ?? 'Unknown User';
            $currentTime = date('Y-m-d H:i:s');

            $quantidade = intval($value);
            if ($quantidade <= 0) {
                continue;
            }

            $grupo = str_replace('quantidade_', '', $key);
            $ids = $_POST["ids_{$grupo}"] ?? '';
            if ($ids === '') {
                continue;
            }
            $ids_array = explode(',', $ids);

            $quantidade = min($quantidade, count($ids_array));
            $ids_to_add = array_slice($ids_array, 0, $quantidade);

            foreach ($ids_to_add as $malote_id) {
                $sql = "UPDATE tblmalotes SET Lote = ?, edited_by = ?, edited_at = ? WHERE MaloteID = ?";
                $stmt = mysqli_prepare($link, $sql);
                mysqli_stmt_bind_param($stmt, "issi", $loteid, $username, $currentTime, $malote_id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                $adicionados++;
            }
        }
    }

    if ($adicionados > 0) {
        $_SESSION['mensagem'] = "Adicionados $adicionados malotes ao lote!";
    } else {
        $_SESSION['erro'] = "Nenhum malote foi adicionado.";
    }

    header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
    exit;
}

// ============================================
// REMOVER MALOTES DO LOTE (COM VERIFICAÇÃO DE BLOQUEIO)
// ============================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['removelote'])) {
    $loteid = intval($_POST['loteid']);
    
    // Verificar se o lote está bloqueado
    if (isLoteBloqueado($link, $loteid)) {
        $_SESSION['erro'] = "Este lote está bloqueado porque todos os malotes já têm passaporte atribuído. Não é possível remover malotes.";
        header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
        exit;
    }
    
    $total_removidos = 0;

    foreach ($_POST as $key => $value) {
        if (strpos($key, 'remover_') === 0) {
            $username = $_SESSION['username'] ?? 'Unknown User';
            $currentTime = date('Y-m-d H:i:s');

            $quantidade = intval($value);
            if ($quantidade <= 0) {
                continue;
            }

            $grupo = str_replace('remover_', '', $key);
            $ids = $_POST["remover_ids_{$grupo}"] ?? '';
            if ($ids === '') {
                continue;
            }
            $ids_array = explode(',', $ids);

            $quantidade = min($quantidade, count($ids_array));
            $ids_to_remove = array_slice($ids_array, 0, $quantidade);

            foreach ($ids_to_remove as $malote_id) {
                $sql = "UPDATE tblmalotes SET Lote = NULL, edited_by = ?, edited_at = ? WHERE MaloteID = ?";
                $stmt = mysqli_prepare($link, $sql);
                mysqli_stmt_bind_param($stmt, "ssi", $username, $currentTime, $malote_id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                $total_removidos++;
            }
        }
    }

    if ($total_removidos > 0) {
        $_SESSION['mensagem'] = "Removidos $total_removidos malotes do lote!";
    } else {
        $_SESSION['erro'] = "Nenhum malote foi removido.";
    }

    header("Location: editarlote.php?" . http_build_query(array_merge($_GET, ['openlote' => $loteid])));
    exit;
}

// ============================================
// FUNÇÃO PARA VERIFICAR SE O LOTE ESTÁ BLOQUEADO
// ============================================
function isLoteBloqueado($link, $loteid) {
    // Verifica se todos os malotes do lote têm passaporte
    $sql = "SELECT 
                COUNT(*) AS total,
                SUM(CASE WHEN Passaporte IS NOT NULL AND Passaporte != '' THEN 1 ELSE 0 END) AS com_passaporte
            FROM tblmalotes 
            WHERE Lote = ? AND Estado != 0";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_bind_param($stmt, "i", $loteid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    // Se não houver malotes, não está bloqueado
    if ($row['total'] == 0) {
        return false;
    }
    
    // Está bloqueado se todos os malotes têm passaporte
    return ($row['total'] == $row['com_passaporte']);
}

// ============================================
// FUNÇÃO PARA OBTER INFORMAÇÃO DOS PASSAPORTES
// ============================================
function getPassaporteInfo($link, $loteid) {
    $sql = "SELECT 
                COUNT(*) AS total,
                SUM(CASE WHEN Passaporte IS NOT NULL AND Passaporte != '' THEN 1 ELSE 0 END) AS com_passaporte,
                SUM(CASE WHEN Passaporte IS NULL OR Passaporte = '' THEN 1 ELSE 0 END) AS sem_passaporte,
                MIN(CAST(Passaporte AS UNSIGNED)) AS passaporte_min,
                MAX(CAST(Passaporte AS UNSIGNED)) AS passaporte_max
            FROM tblmalotes 
            WHERE Lote = ? AND Estado != 0";
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_bind_param($stmt, "i", $loteid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    return $row;
}

// ============================================
// FUNÇÕES DE APOIO
// ============================================

function getMalotesNoLote($link, $loteid) {
    $stmt = $link->prepare("
        SELECT 
            Partsize, 
            Travsize, 
            COUNT(*) AS total, 
            GROUP_CONCAT(MaloteID) AS ids,
            SUM(CASE WHEN Passaporte IS NOT NULL AND Passaporte != '' THEN 1 ELSE 0 END) AS com_passaporte,
            SUM(CASE WHEN Passaporte IS NULL OR Passaporte = '' THEN 1 ELSE 0 END) AS sem_passaporte
        FROM tblmalotes
        WHERE Lote = ? AND Estado != 0
        GROUP BY Partsize, Travsize
        ORDER BY Part_length, Part_width, Part_thick, Trav_length, Trav_width, Part_thick
    ");
    $stmt->bind_param("i", $loteid);
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function getVolumeMalotesLote($link, $loteid) {
    $stmt = $link->prepare("
        SELECT
            COALESCE(SUM(
                CAST(COALESCE(Part_num, 0) AS DECIMAL(15,3)) *
                CAST(COALESCE(Part_length, 0) AS DECIMAL(15,3)) *
                CAST(COALESCE(Part_width, 0) AS DECIMAL(15,3)) *
                CAST(COALESCE(Part_thick, 0) AS DECIMAL(15,3)) +
                CAST(COALESCE(Trav_num, 0) AS DECIMAL(15,3)) *
                CAST(COALESCE(Trav_length, 0) AS DECIMAL(15,3)) *
                CAST(COALESCE(Trav_width, 0) AS DECIMAL(15,3)) *
                CAST(COALESCE(Trav_thick, 0) AS DECIMAL(15,3))
            ), 0) / 1000000000.0 AS VolumeTotal
        FROM tblmalotes
        WHERE Lote = ? AND Estado != 0
    ");
    $stmt->bind_param("i", $loteid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return floatval($row['VolumeTotal']);
}

function getMalotesSemLote($link) {
    $sql = "
        SELECT 
            Partsize, 
            Travsize, 
            COUNT(*) AS total, 
            GROUP_CONCAT(MaloteID) AS ids,
            SUM(CASE WHEN Passaporte IS NOT NULL AND Passaporte != '' THEN 1 ELSE 0 END) AS com_passaporte,
            SUM(CASE WHEN Passaporte IS NULL OR Passaporte = '' THEN 1 ELSE 0 END) AS sem_passaporte
        FROM tblmalotes
        WHERE (Lote = 0 OR Lote IS NULL) AND Estado = 3
        GROUP BY Partsize, Travsize
        ORDER BY Part_length, Part_width, Part_thick, Trav_length, Trav_width, Part_thick
    ";
    $result = mysqli_query($link, $sql);
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    return $rows;
}

function buscarLotes($link, $search = '', $estufa_filtro = '', $pagina = 1, $por_pagina = 20) {
    $offset = ($pagina - 1) * $por_pagina;

    $where_conditions = ["1=1"];
    $params = [];
    $types = "";

    if (!empty($search)) {
        $where_conditions[] = "Lote LIKE ?";
        $params[] = "%$search%";
        $types .= "s";
    }

    if ($estufa_filtro !== '' && $estufa_filtro !== 'todos') {
        $where_conditions[] = "Estufa = ?";
        $params[] = intval($estufa_filtro);
        $types .= "i";
    }

    $where_clause = "WHERE " . implode(" AND ", $where_conditions);

    $count_sql = "SELECT COUNT(*) AS total FROM tbllotes $where_clause";
    if (count($params) > 0) {
        $count_stmt = $link->prepare($count_sql);
        $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_registos = $count_stmt->get_result()->fetch_assoc()['total'];
        $count_stmt->close();
    } else {
        $total_registos = $link->query($count_sql)->fetch_assoc()['total'];
    }

    $sql = "SELECT LoteID, Lote, Estufa, Data
            FROM tbllotes
            $where_clause
            ORDER BY Data DESC, LoteID DESC
            LIMIT ? OFFSET ?";

    $params[] = $por_pagina;
    $params[] = $offset;
    $types .= "ii";

    $stmt = $link->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();

    return [
        'dados' => $stmt->get_result(),
        'total' => $total_registos,
        'pagina_atual' => $pagina,
        'total_paginas' => max(1, ceil($total_registos / $por_pagina)),
        'por_pagina' => $por_pagina
    ];
}

// ============================================
// FUNÇÕES PARA FICHEIROS
// ============================================

function getFicheirosLote($link, $loteid, $onlyActive = true) {
    $sql = "SELECT FicheiroID, TipoFicheiro, NomeFicheiro, CaminhoFicheiro, Tamanho, Extensao, Descricao, 
                   Status, UploadedBy, UploadedAt, EditedBy, EditedAt, DeactivatedBy, DeactivatedAt
            FROM tbllote_ficheiros 
            WHERE LoteID = ?";
    
    if ($onlyActive) {
        $sql .= " AND Status = 1";
    }
    
    $sql .= " ORDER BY TipoFicheiro, UploadedAt DESC";
    
    $stmt = mysqli_prepare($link, $sql);
    mysqli_stmt_bind_param($stmt, "i", $loteid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);
    return $rows;
}

function getTiposFicheiroDisponiveis() {
    return [
        'grafico' => 'Gráfico',
        'tabela_temperaturas' => 'Tabela de Temperaturas',
        'outro' => 'Outro'
    ];
}

function formatFileSize($bytes) {
    if ($bytes == 0) return '0 B';
    $k = 1024;
    $sizes = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes) / log($k));
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}

function getStatusBadge($status) {
    if ($status == 1) {
        return '<span class="badge bg-success">Ativo</span>';
    } else {
        return '<span class="badge bg-danger">Inativo</span>';
    }
}

// ============================================
// PARÂMETROS DE BUSCA E PAGINAÇÃO
// ============================================
$search = isset($_GET['search']) ? $_GET['search'] : '';
$estufa_filtro = isset($_GET['estufa']) ? $_GET['estufa'] : 'todos';
$pagina = isset($_GET['pagina']) ? intval($_GET['pagina']) : 1;
$por_pagina = isset($_GET['por_pagina']) ? intval($_GET['por_pagina']) : 20;
$openlote = isset($_GET['openlote']) ? intval($_GET['openlote']) : 0;

$resultado = buscarLotes($link, $search, $estufa_filtro, $pagina, $por_pagina);
$lotes = $resultado['dados'];
$total_registos = $resultado['total'];
$total_paginas = $resultado['total_paginas'];
$pagina_atual = $resultado['pagina_atual'];

// Malotes sem lote - igual para todos os modais, calculado uma única vez
$malotesSemLote = getMalotesSemLote($link);

$mensagem = $_SESSION['mensagem'] ?? null;
unset($_SESSION['mensagem']);
$erro = $_SESSION['erro'] ?? null;
unset($_SESSION['erro']);

// Sugestão de próximo número de lote (Max + 1)
$sql_maxlote = "SELECT MAX(Lote) AS MaxOfLote FROM tbllotes";
$row_maxlote = mysqli_fetch_assoc(mysqli_query($link, $sql_maxlote));
$novoLoteSugestao = (intval($row_maxlote['MaxOfLote'] ?? 0)) + 1;

// Erros/valores do formulário "Criar Lote" (se o POST tiver falhado a validação)
$criarlote_erros = $_SESSION['criarlote_erros'] ?? ['lote_err' => '', 'estufa_err' => '', 'data_err' => ''];
unset($_SESSION['criarlote_erros']);
$criarlote_valores = $_SESSION['criarlote_valores'] ?? [
    'lote' => $novoLoteSugestao,
    'estufa' => '',
    'data' => date('Y-m-d'),
];
unset($_SESSION['criarlote_valores']);

$showcriarlote = isset($_GET['showcriarlote']);
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <title>Gestão de Lotes</title>
    <style>
        .filtro-bar {
            background: var(--superficie);
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .info-registos {
            background: var(--superficie);
            padding: 10px 15px;
            border-radius: 5px;
            margin-bottom: 15px;
            font-size: 14px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        .pagination { margin: 20px 0; }
        .lote-link { color: #007bff; text-decoration: none; font-weight: 500; }
        .lote-link:hover { text-decoration: underline; color: #0056b3; }
        .badge-estufa {
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
            font-weight: 500;
            background-color: var(--superficie-2);
            color: var(--texto);
        }
        .modal-body { max-height: 75vh; overflow-y: auto; }
        /* Estilos para os cards e tabelas */
        .card {
            border-radius: 10px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        .card-header {
            background-color: var(--superficie-2);
            border-bottom: 1px solid var(--borda);
        }
        .card-header h6 {
            font-weight: 600;
        }

        /* Estilos para a tabela de ficheiros */
        .badge {
            font-size: 10px;
        }

        /* Estilos para os grupos de botões */
        .btn-group-sm .btn {
            padding: 2px 6px;
            font-size: 12px;
        }

        /* Estilos para ficheiros inativos */
        .table-secondary {
            opacity: 0.7;
        }
        .table-secondary:hover {
            opacity: 1;
        }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>

    <div class="main-container">
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2><i class="fas fa-boxes"></i> Gestão de Lotes</h2>
                    <p class="text-muted mb-0">Consultar, editar e gerir malotes por lote</p>
                </div>
                <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalCriarLote">
                    <i class="fas fa-plus"></i> Novo Lote
                </button>
            </div>

            <?php if ($mensagem): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($mensagem) ?>
                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($erro): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($erro) ?>
                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Filtros -->
            <div class="filtro-bar">
                <form method="GET" class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-search"></i> Pesquisar</label>
                        <input type="text" class="form-control" name="search"
                               placeholder="Nº de Lote..."
                               value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><i class="fas fa-filter"></i> Estufa</label>
                        <select class="form-select" name="estufa">
                            <option value="todos" <?= $estufa_filtro == 'todos' ? 'selected' : '' ?>>Todas</option>
                            <option value="1" <?= $estufa_filtro == '1' ? 'selected' : '' ?>>Estufa 1</option>
                            <option value="2" <?= $estufa_filtro == '2' ? 'selected' : '' ?>>Estufa 2</option>
                            <option value="3" <?= $estufa_filtro == '3' ? 'selected' : '' ?>>Estufa 3</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-search"></i> Filtrar
                        </button>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <a href="editarlote.php" class="btn btn-outline-secondary w-100">
                            <i class="fas fa-sync"></i> Limpar
                        </a>
                    </div>
                </form>
            </div>

            <div class="info-registos d-flex justify-content-between align-items-center">
                <div>
                    <i class="fas fa-chart-line"></i>
                    Total de registos: <strong><?= number_format($total_registos, 0, ',', '.') ?></strong>
                    <?php if ($total_registos > 0): ?>
                        | Página <strong><?= $pagina_atual ?></strong> de <strong><?= $total_paginas ?></strong>
                    <?php endif; ?>
                </div>
                <div style="width: 160px;">
                    <select id="porPagina" class="form-select form-select-sm">
                        <option value="20" <?= $por_pagina == 20 ? 'selected' : '' ?>>20 por página</option>
                        <option value="50" <?= $por_pagina == 50 ? 'selected' : '' ?>>50 por página</option>
                        <option value="100" <?= $por_pagina == 100 ? 'selected' : '' ?>>100 por página</option>
                    </select>
                </div>
            </div>

            <?php
            // Buscar todos os lotes da página para um array, para podermos
            // percorrer a lista duas vezes (uma para a tabela, outra para os modais)
            // sem colocar os modais dentro do <tbody> (HTML inválido que o browser "corrige"
            // sozinho, movendo os <div> do modal para fora da tabela).
            $lotesArray = [];
            while ($row = $lotes->fetch_assoc()) {
                $row['malotesNoLote'] = getMalotesNoLote($link, $row['LoteID']);
                $row['volumeTotal'] = getVolumeMalotesLote($link, $row['LoteID']);
                // ADICIONAR ESTA LINHA PARA OBTER OS FICHEIROS
                $row['ficheiros'] = getFicheirosLote($link, $row['LoteID'], true); // true = apenas ativos
                $lotesArray[] = $row;
            }
            ?>

            <?php if (count($lotesArray) === 0): ?>
                <div class="alert alert-info text-center py-4">
                    <i class="fas fa-inbox fa-2x mb-2"></i><br>
                    Nenhum lote encontrado.
                </div>
            <?php else: ?>
                <div class="table-container">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Lote</th>
                                    <th>Data</th>
                                    <th>Malotes no Lote</th>
                                    <th>Passaportes</th>
                                    <th>Cúbico Total</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($lotesArray as $row):
                                    $loteid = $row['LoteID'];
                                    $countNoLote = array_sum(array_column($row['malotesNoLote'], 'total'));
                                ?>
                                    <tr>
                                        <td>
                                            Lote <?= htmlspecialchars($row['Lote']) ?>/<?= htmlspecialchars($row['Estufa']) ?>
                                        </td>
                                        <td><?= htmlspecialchars($row['Data']) ?></td>
                                        <td><?= $countNoLote ?></td>
                                        <?php 
                                        $passaporte_info = getPassaporteInfo($link, $row['LoteID']);
                                        $lote_bloqueado = isLoteBloqueado($link, $row['LoteID']);
                                        ?>
                                        <td>
                                            <?php if ($passaporte_info && $passaporte_info['com_passaporte'] > 0): ?>
                                                    <?= $passaporte_info['passaporte_min'] ?> - <?= $passaporte_info['passaporte_max'] ?>
                                            <?php else: ?>
                                                <span class="text-muted">Sem passaportes</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($row['volumeTotal'] > 0): ?>
                                                <?= number_format($row['volumeTotal'], 3, ',', '.') ?> m³
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-1 flex-wrap">
                                                <button type="button" class="btn btn-primary btn-sm"
                                                        data-bs-toggle="modal" data-bs-target="#modalLote<?= $loteid ?>">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button type="button" class="btn btn-info btn-sm"
                                                        onclick="window.open('passaporte_report.php?loteid=<?= $loteid ?>')"
                                                        title="Imprimir Passaportes">
                                                    <i class="bi bi-printer-fill"></i>
                                                </button>
                                                <button type="button" class="btn btn-info btn-sm"
                                                        onclick="window.open('lote_report.php?loteid=<?= $loteid ?>')"
                                                        title="Imprimir Relatório do Lote">
                                                    <i class="fas fa-file-alt"></i>
                                                </button>
                                                <?php 
                                                // Verificar se existem ficheiros do tipo gráfico ativos
                                                $tem_graficos = false;
                                                $tem_tabelas = false;
                                                if (isset($row['ficheiros'])) {
                                                    foreach ($row['ficheiros'] as $f) {
                                                        if ($f['Status'] == 1) {
                                                            if ($f['TipoFicheiro'] == 'grafico') $tem_graficos = true;
                                                            if ($f['TipoFicheiro'] == 'tabela_temperaturas') $tem_tabelas = true;
                                                        }
                                                    }
                                                }
                                                ?>
                                                <?php if ($tem_graficos): ?>
                                                    <button type="button" class="btn btn-success btn-sm" 
                                                            onclick="window.open('imprimir_ficheiros_lote.php?loteid=<?= $loteid ?>&tipo=grafico', '_blank')"
                                                            title="Imprimir Gráficos do Lote">
                                                        <i class="fas fa-chart-line"></i>
                                                    </button>
                                                <?php endif; ?>
                                                <?php if ($tem_tabelas): ?>
                                                    <button type="button" class="btn btn-warning btn-sm" 
                                                            onclick="window.open('imprimir_ficheiros_lote.php?loteid=<?= $loteid ?>&tipo=tabela_temperaturas', '_blank')"
                                                            title="Imprimir Tabelas de Temperaturas">
                                                        <i class="fas fa-table"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- ==========================================
                     MODAIS DOS LOTES
                     Renderizados FORA da <table>, para evitar HTML inválido
                     (o browser não aceita <div> como filho direto de <tbody>/<tr>
                     e move-os de forma imprevisível no DOM).
                     ========================================== -->
                <!-- MODAL DO LOTE -->
                <?php foreach ($lotesArray as $row):
                    $loteid = $row['LoteID'];
                    $malotesNoLote = $row['malotesNoLote'];
                    $countNoLote = array_sum(array_column($malotesNoLote, 'total'));
                    $tipos = getTiposFicheiroDisponiveis();
                    $is_admin = $_SESSION['role'] ?? 'user' === 'admin';
                ?>
                    <div class="modal fade" id="modalLote<?= $loteid ?>" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-xl">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">
                                        <i class="fas fa-box"></i> Lote <?= htmlspecialchars($row['Lote']) ?>
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <!-- ==========================================
                                        ATUALIZAR INFORMAÇÃO DO LOTE
                                        ========================================== -->
                                    <form method="post" class="row g-3 align-items-end mb-4">
                                        <input type="hidden" name="loteid" value="<?= $loteid ?>">
                                        <div class="col-md-2">
                                            <label class="form-label">Lote</label>
                                            <input type="text" name="lote" class="form-control"
                                                value="<?= htmlspecialchars($row['Lote']) ?>">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Estufa</label>
                                            <select name="estufa" class="form-control">
                                                <option value="1" <?= $row['Estufa'] == 1 ? 'selected' : '' ?>>Estufa 1</option>
                                                <option value="2" <?= $row['Estufa'] == 2 ? 'selected' : '' ?>>Estufa 2</option>
                                                <option value="3" <?= $row['Estufa'] == 3 ? 'selected' : '' ?>>Estufa 3</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Data</label>
                                            <input type="date" name="data" class="form-control"
                                                value="<?= htmlspecialchars($row['Data']) ?>">
                                        </div>
                                        <div class="col-md-2">
                                            <button type="submit" name="atualizarlote" class="btn btn-secondary w-100">
                                                <i class="fas fa-save"></i> Atualizar
                                            </button>
                                        </div>
                                    </form>

                                    <!-- ==========================================
                                        GESTÃO DE FICHEIROS DO LOTE
                                        ========================================== -->
                                    <div class="row mb-4">
                                        <div class="col-12">
                                            <div class="card">
                                                <div class="card-header">
                                                    <h6 class="mb-0"><i class="fas fa-files"></i> Ficheiros do Lote</h6>
                                                </div>
                                                <div class="card-body">
                                                    <!-- Upload de novo ficheiro -->
                                                    <form method="post" enctype="multipart/form-data" class="row g-3 align-items-end mb-3">
                                                        <input type="hidden" name="loteid" value="<?= $loteid ?>">
                                                        <div class="col-md-3">
                                                            <label class="form-label">Tipo de Ficheiro</label>
                                                            <select name="tipo_ficheiro" class="form-select form-select-sm" required>
                                                                <option value="">Selecione...</option>
                                                                <?php foreach ($tipos as $key => $label): ?>
                                                                    <option value="<?= $key ?>"><?= $label ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <label class="form-label">Ficheiro</label>
                                                            <input type="file" name="ficheiro" class="form-control form-control-sm" required>
                                                        </div>
                                                        <div class="col-md-3">
                                                            <label class="form-label">Descrição (opcional)</label>
                                                            <input type="text" name="descricao_ficheiro" class="form-control form-control-sm" placeholder="Breve descrição...">
                                                        </div>
                                                        <div class="col-md-2">
                                                            <button type="submit" name="adicionar_ficheiro" class="btn btn-success btn-sm w-100">
                                                                <i class="fas fa-upload"></i> Upload
                                                            </button>
                                                        </div>
                                                    </form>

                                                    <!-- Lista de ficheiros -->
                                                    <?php 
                                                    $ficheiros = $row['ficheiros'] ?? [];
                                                    $ficheiros_ativos = array_filter($ficheiros, function($f) { return $f['Status'] == 1; });
                                                    $ficheiros_inativos = array_filter($ficheiros, function($f) { return $f['Status'] == 0; });
                                                    ?>
                                                    
                                                    <?php if (empty($ficheiros)): ?>
                                                        <p class="text-muted text-center small">Nenhum ficheiro associado a este lote.</p>
                                                    <?php else: ?>
                                                        <!-- Ficheiros Ativos -->
                                                        <?php if (!empty($ficheiros_ativos)): ?>
                                                            <h6 class="text-success"><i class="fas fa-check-circle"></i> Ficheiros Ativos</h6>
                                                            <div class="table-responsive">
                                                                <table class="table table-sm table-bordered">
                                                                    <thead>
                                                                        <tr>
                                                                            <th>Tipo</th>
                                                                            <th>Nome</th>
                                                                            <th>Descrição</th>
                                                                            <th>Tamanho</th>
                                                                            <th>Upload</th>
                                                                            <th>Ações</th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        <?php foreach ($ficheiros_ativos as $ficheiro): 
                                                                            $tipo_label = $tipos[$ficheiro['TipoFicheiro']] ?? $ficheiro['TipoFicheiro'];
                                                                        ?>
                                                                            <tr>
                                                                                <td>
                                                                                    <span class="badge bg-info"><?= htmlspecialchars($tipo_label) ?></span>
                                                                                </td>
                                                                                <td>
                                                                                    <a href="download_file.php?ficheiroid=<?= $ficheiro['FicheiroID'] ?>&loteid=<?= $loteid ?>" target="_blank">
                                                                                        <i class="fas fa-file"></i> <?= htmlspecialchars($ficheiro['NomeFicheiro']) ?>
                                                                                    </a>
                                                                                </td>
                                                                                <td>
                                                                                    <form method="post" class="d-flex">
                                                                                        <input type="hidden" name="loteid" value="<?= $loteid ?>">
                                                                                        <input type="hidden" name="ficheiroid" value="<?= $ficheiro['FicheiroID'] ?>">
                                                                                        <input type="text" name="descricao" class="form-control form-control-sm" 
                                                                                            value="<?= htmlspecialchars($ficheiro['Descricao'] ?? '') ?>" 
                                                                                            title="<?= htmlspecialchars($ficheiro['Descricao'] ?? '') ?>"
                                                                                            style="width: 150px;">
                                                                                        <button type="submit" name="atualizar_descricao" class="btn btn-sm btn-outline-secondary ms-1">
                                                                                            <i class="fas fa-save"></i>
                                                                                        </button>
                                                                                    </form>
                                                                                </td>
                                                                                <td><?= formatFileSize($ficheiro['Tamanho']) ?></td>
                                                                                <td>
                                                                                    <small>
                                                                                        <?= date('d/m/Y H:i', strtotime($ficheiro['UploadedAt'])) ?>
                                                                                    </small>
                                                                                </td>
                                                                                <td>
                                                                                    <div class="btn-group btn-group-sm">
                                                                                        <form method="post" class="d-inline">
                                                                                            <input type="hidden" name="loteid" value="<?= $loteid ?>">
                                                                                            <input type="hidden" name="ficheiroid" value="<?= $ficheiro['FicheiroID'] ?>">
                                                                                            <button type="submit" name="desativar_ficheiro" class="btn btn-warning" 
                                                                                                    onclick="return confirm('Desativar este ficheiro? Ele poderá ser reativado posteriormente.')">
                                                                                                <i class="fas fa-eye-slash"></i>
                                                                                            </button>
                                                                                        </form>
                                                                                        <?php if ($is_admin): ?>
                                                                                            <form method="post" class="d-inline">
                                                                                                <input type="hidden" name="loteid" value="<?= $loteid ?>">
                                                                                                <input type="hidden" name="ficheiroid" value="<?= $ficheiro['FicheiroID'] ?>">
                                                                                                <button type="submit" name="remover_ficheiro_fisico" class="btn btn-danger" 
                                                                                                        onclick="return confirm('ATENÇÃO: Esta ação remove o ficheiro fisicamente do servidor. Continuar?')">
                                                                                                    <i class="fas fa-trash"></i>
                                                                                                </button>
                                                                                            </form>
                                                                                        <?php endif; ?>
                                                                                    </div>
                                                                                </td>
                                                                            </tr>
                                                                        <?php endforeach; ?>
                                                                    </tbody>
                                                                </table>
                                                            </div>
                                                        <?php endif; ?>
                                                        
                                                        <!-- Ficheiros Inativos -->
                                                        <?php if (!empty($ficheiros_inativos)): ?>
                                                            <h6 class="text-danger mt-3"><i class="fas fa-eye-slash"></i> Ficheiros Inativos</h6>
                                                            <div class="table-responsive">
                                                                <table class="table table-sm table-bordered table-secondary">
                                                                    <thead>
                                                                        <tr>
                                                                            <th>Tipo</th>
                                                                            <th>Nome</th>
                                                                            <th>Descrição</th>
                                                                            <th>Tamanho</th>
                                                                            <th>Desativado por</th>
                                                                            <th>Ações</th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        <?php foreach ($ficheiros_inativos as $ficheiro): 
                                                                            $tipo_label = $tipos[$ficheiro['TipoFicheiro']] ?? $ficheiro['TipoFicheiro'];
                                                                        ?>
                                                                            <tr>
                                                                                <td>
                                                                                    <span class="badge bg-secondary"><?= htmlspecialchars($tipo_label) ?></span>
                                                                                    <span class="badge bg-danger">Inativo</span>
                                                                                </td>
                                                                                <td>
                                                                                    <i class="fas fa-file text-muted"></i> 
                                                                                    <?= htmlspecialchars($ficheiro['NomeFicheiro']) ?>
                                                                                </td>
                                                                                <td>
                                                                                    <form method="post" class="d-flex">
                                                                                        <input type="hidden" name="loteid" value="<?= $loteid ?>">
                                                                                        <input type="hidden" name="ficheiroid" value="<?= $ficheiro['FicheiroID'] ?>">
                                                                                        <input type="text" name="descricao" class="form-control form-control-sm" 
                                                                                            value="<?= htmlspecialchars($ficheiro['Descricao'] ?? '') ?>" 
                                                                                            style="width: 150px;">
                                                                                        <button type="submit" name="atualizar_descricao" class="btn btn-sm btn-outline-secondary ms-1">
                                                                                            <i class="fas fa-save"></i>
                                                                                        </button>
                                                                                    </form>
                                                                                </td>
                                                                                <td><?= formatFileSize($ficheiro['Tamanho']) ?></td>
                                                                                <td>
                                                                                    <small>
                                                                                        <strong><?= htmlspecialchars($ficheiro['DeactivatedBy'] ?? '') ?></strong><br>
                                                                                        <?= isset($ficheiro['DeactivatedAt']) ? date('d/m/Y H:i', strtotime($ficheiro['DeactivatedAt'])) : '' ?>
                                                                                    </small>
                                                                                </td>
                                                                                <td>
                                                                                    <div class="btn-group btn-group-sm">
                                                                                        <form method="post" class="d-inline">
                                                                                            <input type="hidden" name="loteid" value="<?= $loteid ?>">
                                                                                            <input type="hidden" name="ficheiroid" value="<?= $ficheiro['FicheiroID'] ?>">
                                                                                            <button type="submit" name="reativar_ficheiro" class="btn btn-success">
                                                                                                <i class="fas fa-eye"></i> Reativar
                                                                                            </button>
                                                                                        </form>
                                                                                        <?php if ($is_admin): ?>
                                                                                            <form method="post" class="d-inline">
                                                                                                <input type="hidden" name="loteid" value="<?= $loteid ?>">
                                                                                                <input type="hidden" name="ficheiroid" value="<?= $ficheiro['FicheiroID'] ?>">
                                                                                                <button type="submit" name="remover_ficheiro_fisico" class="btn btn-danger" 
                                                                                                        onclick="return confirm('ATENÇÃO: Esta ação remove o ficheiro fisicamente do servidor. Continuar?')">
                                                                                                    <i class="fas fa-trash"></i>
                                                                                                </button>
                                                                                            </form>
                                                                                        <?php endif; ?>
                                                                                    </div>
                                                                                </td>
                                                                            </tr>
                                                                        <?php endforeach; ?>
                                                                    </tbody>
                                                                </table>
                                                            </div>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- ==========================================
                                        GESTÃO DE MALOTES - COM INDICADOR DE BLOQUEIO E INTERVALO DE PASSAPORTES
                                        ========================================== -->
                                    <?php 
                                    // Verificar se o lote está bloqueado
                                    $lote_bloqueado = isLoteBloqueado($link, $loteid);
                                    $passaporte_info = getPassaporteInfo($link, $loteid);
                                    ?>

                                    <div class="row">
                                        <!-- Informação de Passaportes -->
                                        <?php if ($passaporte_info && $passaporte_info['total'] > 0): ?>
                                            <div class="col-12 mb-3">
                                                <div class="alert alert-info">
                                                    <i class="fas fa-info-circle"></i>
                                                    <strong>Status dos Passaportes:</strong> 
                                                    <?= $passaporte_info['com_passaporte'] ?> malotes 
                                                    <?php if ($passaporte_info['com_passaporte'] > 0): ?>
                                                        (<?= $passaporte_info['passaporte_min'] ?> - <?= $passaporte_info['passaporte_max'] ?>)
                                                    <?php endif; ?>
                                                    <?php if ($passaporte_info['sem_passaporte'] > 0): ?>
                                                        <span class="badge bg-warning ms-2"><?= $passaporte_info['sem_passaporte'] ?> sem passaporte</span>
                                                    <?php endif; ?>
                                                    <?php if ($lote_bloqueado): ?>
                                                        <span class="badge bg-danger ms-2"><i class="fas fa-lock"></i> Bloqueado</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-success ms-2"><i class="fas fa-unlock"></i> Desbloqueado</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="col-md-6">
                                            <div class="card">
                                                <div class="card-header">
                                                    <h6 class="mb-0"><i class="fas fa-plus-circle"></i> Malotes sem Lote</h6>
                                                </div>
                                                <div class="card-body">
                                                    <form method="post">
                                                        <input type="hidden" name="loteid" value="<?= $loteid ?>">
                                                        <div style="max-height: 400px; overflow-y: auto;">
                                                            <?php if ($lote_bloqueado): ?>
                                                                <div class="text-center text-muted py-3">
                                                                    <i class="fas fa-lock fa-2x mb-2"></i>
                                                                    <p>Lote bloqueado. Não é possível adicionar malotes.</p>
                                                                </div>
                                                            <?php else: ?>
                                                                <table class="table table-sm">
                                                                    <thead>
                                                                        <tr>
                                                                            <th>Madeira</th>
                                                                            <th>Travamentos</th>
                                                                            <th>Adicionar</th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        <?php foreach ($malotesSemLote as $ms):
                                                                            $partsize = $ms['Partsize'];
                                                                            $travsize = $ms['Travsize'];
                                                                            $disponiveis = $ms['total'];
                                                                            $com_passaporte = $ms['com_passaporte'];
                                                                            $sem_passaporte = $ms['sem_passaporte'];
                                                                            $ids = $ms['ids'];
                                                                            $grupo = $partsize . '_' . $travsize;
                                                                        ?>
                                                                            <tr>
                                                                                <td><?= htmlspecialchars($partsize) ?></td>
                                                                                <td><?= htmlspecialchars($travsize) ?></td>
                                                                                <td>
                                                                                    <input type="number"
                                                                                        name="quantidade_<?= $grupo ?>"
                                                                                        min="0" max="<?= $sem_passaporte ?>"
                                                                                        value="0" class="form-control form-control-sm"
                                                                                        style="width: 80px; display:inline-block;">
                                                                                    <span class="text-muted small">de <?= $sem_passaporte ?></span>
                                                                                    <input type="hidden" name="ids_<?= $grupo ?>" value="<?= $ids ?>">
                                                                                </td>
                                                                            </tr>
                                                                        <?php endforeach; ?>
                                                                        <?php if (empty($malotesSemLote)): ?>
                                                                            <tr><td colspan="5" class="text-muted text-center">Sem malotes disponíveis.</td></tr>
                                                                        <?php endif; ?>
                                                                    </tbody>
                                                                </table>
                                                            <?php endif; ?>
                                                        </div>
                                                        <?php if (!$lote_bloqueado): ?>
                                                            <button type="submit" name="addtolote" class="btn btn-primary btn-sm mt-2">
                                                                <i class="fas fa-plus"></i> Adicionar ao Lote
                                                            </button>
                                                        <?php endif; ?>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <div class="card">
                                                <div class="card-header">
                                                    <h6 class="mb-0">
                                                        <i class="fas fa-list"></i> Malotes no Lote (<?= $countNoLote ?>)
                                                        <?php if ($row['volumeTotal'] > 0): ?>
                                                            <small class="text-muted">— <?= number_format($row['volumeTotal'], 3, ',', '.') ?> m³</small>
                                                        <?php endif; ?>
                                                    </h6>
                                                </div>
                                                <div class="card-body">
                                                    <form method="post">
                                                        <input type="hidden" name="loteid" value="<?= $loteid ?>">
                                                        <div style="max-height: 400px; overflow-y: auto;">
                                                            <?php if ($lote_bloqueado): ?>
                                                                <div class="text-center text-muted py-3">
                                                                    <i class="fas fa-lock fa-2x mb-2"></i>
                                                                    <p>Lote bloqueado. Não é possível remover malotes.</p>
                                                                </div>
                                                            <?php else: ?>
                                                                <table class="table table-sm">
                                                                    <thead>
                                                                        <tr>
                                                                            <th>Madeira</th>
                                                                            <th>Travamentos</th>
                                                                            <th>Remover</th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        <?php foreach ($malotesNoLote as $mn):
                                                                            $partsize = $mn['Partsize'];
                                                                            $travsize = $mn['Travsize'];
                                                                            $total = $mn['total'];
                                                                            $com_passaporte = $mn['com_passaporte'];
                                                                            $sem_passaporte = $mn['sem_passaporte'];
                                                                            $ids = $mn['ids'];
                                                                            $grupo = $partsize . '_' . $travsize;
                                                                        ?>
                                                                            <tr>
                                                                                <td><?= htmlspecialchars($partsize) ?></td>
                                                                                <td><?= htmlspecialchars($travsize) ?></td>
                                                                                <td>
                                                                                    <input type="number"
                                                                                        name="remover_<?= $grupo ?>"
                                                                                        min="0" max="<?= $sem_passaporte ?>"
                                                                                        value="0" class="form-control form-control-sm"
                                                                                        style="width: 80px; display:inline-block;">
                                                                                    <span class="text-muted small">de <?= $sem_passaporte ?></span>
                                                                                    <input type="hidden" name="remover_ids_<?= $grupo ?>" value="<?= $ids ?>">
                                                                                </td>
                                                                            </tr>
                                                                        <?php endforeach; ?>
                                                                        <?php if (empty($malotesNoLote)): ?>
                                                                            <tr><td colspan="6" class="text-muted text-center">Nenhum malote neste lote.</td></tr>
                                                                        <?php endif; ?>
                                                                    </tbody>
                                                                </table>
                                                            <?php endif; ?>
                                                        </div>
                                                        <?php if (!$lote_bloqueado): ?>
                                                            <button type="submit" name="removelote" class="btn btn-danger btn-sm mt-2">
                                                                <i class="fas fa-trash"></i> Remover do Lote
                                                            </button>
                                                        <?php endif; ?>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <!-- Paginação -->
                <?php if ($total_paginas > 1): ?>
                <nav aria-label="Navegação de páginas">
                    <ul class="pagination justify-content-center">
                        <li class="page-item <?= $pagina_atual == 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?search=<?= urlencode($search) ?>&estufa=<?= $estufa_filtro ?>&pagina=1&por_pagina=<?= $por_pagina ?>">
                                <i class="fas fa-angle-double-left"></i>
                            </a>
                        </li>
                        <li class="page-item <?= $pagina_atual == 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?search=<?= urlencode($search) ?>&estufa=<?= $estufa_filtro ?>&pagina=<?= $pagina_atual - 1 ?>&por_pagina=<?= $por_pagina ?>">
                                <i class="fas fa-angle-left"></i>
                            </a>
                        </li>
                        <?php
                        $inicio = max(1, $pagina_atual - 2);
                        $fim = min($total_paginas, $pagina_atual + 2);
                        if ($inicio > 1) {
                            echo '<li class="page-item"><a class="page-link" href="?search=' . urlencode($search) . '&estufa=' . $estufa_filtro . '&pagina=1&por_pagina=' . $por_pagina . '">1</a></li>';
                            if ($inicio > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                        for ($i = $inicio; $i <= $fim; $i++) {
                            $active = $i == $pagina_atual ? 'active' : '';
                            echo '<li class="page-item ' . $active . '"><a class="page-link" href="?search=' . urlencode($search) . '&estufa=' . $estufa_filtro . '&pagina=' . $i . '&por_pagina=' . $por_pagina . '">' . $i . '</a></li>';
                        }
                        if ($fim < $total_paginas) {
                            if ($fim < $total_paginas - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                            echo '<li class="page-item"><a class="page-link" href="?search=' . urlencode($search) . '&estufa=' . $estufa_filtro . '&pagina=' . $total_paginas . '&por_pagina=' . $por_pagina . '">' . $total_paginas . '</a></li>';
                        }
                        ?>
                        <li class="page-item <?= $pagina_atual == $total_paginas ? 'disabled' : '' ?>">
                            <a class="page-link" href="?search=<?= urlencode($search) ?>&estufa=<?= $estufa_filtro ?>&pagina=<?= $pagina_atual + 1 ?>&por_pagina=<?= $por_pagina ?>">
                                <i class="fas fa-angle-right"></i>
                            </a>
                        </li>
                        <li class="page-item <?= $pagina_atual == $total_paginas ? 'disabled' : '' ?>">
                            <a class="page-link" href="?search=<?= urlencode($search) ?>&estufa=<?= $estufa_filtro ?>&pagina=<?= $total_paginas ?>&por_pagina=<?= $por_pagina ?>">
                                <i class="fas fa-angle-double-right"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
            <?php endif; ?>

            <!-- Modal: Criar Lote -->
            <div class="modal fade" id="modalCriarLote" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="post" action="editarlote.php">
                            <div class="modal-header">
                                <h5 class="modal-title"><i class="fas fa-plus-circle"></i> Criar Novo Lote</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label"><b>Lote</b></label>
                                    <input type="text" name="lote"
                                           class="form-control <?= !empty($criarlote_erros['lote_err']) ? 'is-invalid' : '' ?>"
                                           value="<?= htmlspecialchars($criarlote_valores['lote']) ?>">
                                    <span class="invalid-feedback"><?= htmlspecialchars($criarlote_erros['lote_err']) ?></span>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label"><b>Estufa</b></label>
                                    <select name="estufa" class="form-select <?= !empty($criarlote_erros['estufa_err']) ? 'is-invalid' : '' ?>">
                                        <option value="" <?= $criarlote_valores['estufa'] === '' ? 'selected' : '' ?>>Escolhe a estufa</option>
                                        <option value="1" <?= $criarlote_valores['estufa'] == '1' ? 'selected' : '' ?>>Estufa 1</option>
                                        <option value="2" <?= $criarlote_valores['estufa'] == '2' ? 'selected' : '' ?>>Estufa 2</option>
                                        <option value="3" <?= $criarlote_valores['estufa'] == '3' ? 'selected' : '' ?>>Estufa 3</option>
                                    </select>
                                    <span class="invalid-feedback"><?= htmlspecialchars($criarlote_erros['estufa_err']) ?></span>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label"><b>Data</b></label>
                                    <input type="date" name="data"
                                           class="form-control <?= !empty($criarlote_erros['data_err']) ? 'is-invalid' : '' ?>"
                                           value="<?= htmlspecialchars($criarlote_valores['data']) ?>">
                                    <span class="invalid-feedback"><?= htmlspecialchars($criarlote_erros['data_err']) ?></span>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="submit" name="criarlote" class="btn btn-success">
                                    <i class="fas fa-save"></i> Criar Lote
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    document.getElementById('porPagina').addEventListener('change', function() {
        var url = new URL(window.location.href);
        url.searchParams.set('por_pagina', this.value);
        url.searchParams.set('pagina', 1);
        window.location.href = url.toString();
    });

    document.addEventListener('DOMContentLoaded', function() {
        const alerts = document.querySelectorAll('.alert-dismissible');
        alerts.forEach(alert => {
            setTimeout(() => {
                const closeButton = alert.querySelector('.btn-close');
                if (closeButton) closeButton.click();
            }, 5000);
        });

        <?php if ($openlote): ?>
        var modalEl = document.getElementById('modalLote<?= $openlote ?>');
        if (modalEl) {
            var modal = new bootstrap.Modal(modalEl);
            modal.show();
        }
        <?php endif; ?>

        <?php if ($showcriarlote): ?>
        var modalCriarEl = document.getElementById('modalCriarLote');
        if (modalCriarEl) {
            var modalCriar = new bootstrap.Modal(modalCriarEl);
            modalCriar.show();
        }
        <?php endif; ?>
    });
    </script>
</body>
</html>