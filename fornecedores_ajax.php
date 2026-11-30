<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';
require_once 'config.php';
checkAuth();

define('UPLOAD_DIR', __DIR__ . '/uploads/fornecedores/');
define('UPLOAD_URL_BASE', 'uploads/fornecedores/');

if (!is_dir(UPLOAD_DIR)) {
    @mkdir(UPLOAD_DIR, 0755, true);
}

function jsonOut($data) {
    echo json_encode($data);
    exit;
}

function jsonErr($msg, $code = 400) {
    http_response_code($code);
    jsonOut(['success' => false, 'error' => $msg]);
}

function bindAndRun(mysqli $link, string $sql, string $types = '', array $params = []) {
    $stmt = $link->prepare($sql);
    if (!$stmt) {
        jsonErr('Erro SQL (prepare): ' . $link->error, 500);
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
        jsonErr('Erro SQL (execute): ' . $stmt->error, 500);
    }
    return $stmt;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {

    /* ==================== FORNECEDORES ==================== */

    case 'list_fornecedores': {
        $texto    = trim($_GET['texto'] ?? '');
        $ativo    = $_GET['ativo'] ?? '1';
        $distrito = trim($_GET['distrito'] ?? '');

        $sql = "SELECT f.FornecedorID, f.Codigo, f.Nome, f.NIF, f.Localidade, f.Distrito, f.Telefone, f.Ativo,
                    (SELECT GROUP_CONCAT(DISTINCT c.Tipo ORDER BY c.Tipo SEPARATOR ',')
                     FROM tblcertificadosfornecedor c
                     WHERE c.FornecedorID = f.FornecedorID
                       AND c.Estado = 'Válido'
                       AND (c.DataValidade IS NULL OR c.DataValidade >= CURDATE())
                    ) AS CertificacoesValidas
                FROM tblfornecedores f WHERE 1=1";
        $types = '';
        $params = [];

        if ($texto !== '') {
            $sql .= " AND (Codigo LIKE ? OR Nome LIKE ? OR NIF LIKE ? OR Localidade LIKE ?)";
            $like = '%' . $texto . '%';
            $types .= 'ssss';
            array_push($params, $like, $like, $like, $like);
        }
        if ($ativo !== '') {
            $sql .= " AND Ativo = ?";
            $types .= 'i';
            $params[] = (int)$ativo;
        }
        if ($distrito !== '') {
            $sql .= " AND Distrito = ?";
            $types .= 's';
            $params[] = $distrito;
        }
        $sql .= " ORDER BY f.Nome ASC";

        $stmt = bindAndRun($link, $sql, $types, $params);
        $res = $stmt->get_result();
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        jsonOut(['success' => true, 'data' => $rows]);
    }

    case 'get_fornecedor': {
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) jsonErr('ID inválido');

        $stmt = bindAndRun($link, "SELECT * FROM tblfornecedores WHERE FornecedorID = ?", 'i', [$id]);
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        if (!$row) jsonErr('Fornecedor não encontrado', 404);

        $stmt2 = bindAndRun($link, "SELECT * FROM tblfornecedores_codigos WHERE FornecedorID = ? ORDER BY CodigoExterno", 'i', [$id]);
        $res2 = $stmt2->get_result();
        $codigos = [];
        while ($c = $res2->fetch_assoc()) $codigos[] = $c;

        jsonOut(['success' => true, 'data' => $row, 'codigos_externos' => $codigos]);
    }

    case 'save_fornecedor': {
        $id           = (int)($_POST['FornecedorID'] ?? 0);
        $codigo       = trim($_POST['Codigo'] ?? '');
        $nome         = trim($_POST['Nome'] ?? '');
        $nif          = trim($_POST['NIF'] ?? '') ?: null;
        $morada       = trim($_POST['Morada'] ?? '') ?: null;
        $codigoPostal = trim($_POST['CodigoPostal'] ?? '') ?: null;
        $localidade   = trim($_POST['Localidade'] ?? '') ?: null;
        $distrito     = trim($_POST['Distrito'] ?? '') ?: null;
        $pais         = trim($_POST['Pais'] ?? '') ?: 'Portugal';
        $telefone     = trim($_POST['Telefone'] ?? '') ?: null;
        $telemovel    = trim($_POST['Telemovel'] ?? '') ?: null;
        $email        = trim($_POST['Email'] ?? '') ?: null;
        $website      = trim($_POST['Website'] ?? '') ?: null;
        $iban         = trim($_POST['IBAN'] ?? '') ?: null;
        $ativo        = isset($_POST['Ativo']) && $_POST['Ativo'] == '1' ? 1 : 0;
        $observacoes  = trim($_POST['Observacoes'] ?? '') ?: null;

        if ($codigo === '' || $nome === '') {
            jsonErr('Código e Nome são obrigatórios.');
        }

        // Validar duplicação de código (exceto o próprio registo)
        $stmtChk = bindAndRun($link,
            "SELECT FornecedorID FROM tblfornecedores WHERE Codigo = ? AND FornecedorID <> ?",
            'si', [$codigo, $id]);
        if ($stmtChk->get_result()->fetch_assoc()) {
            jsonErr('Já existe outro fornecedor com esse código.');
        }

        if ($id > 0) {
            $sql = "UPDATE tblfornecedores SET
                        Codigo=?, Nome=?, NIF=?, Morada=?, CodigoPostal=?, Localidade=?, Distrito=?,
                        Pais=?, Telefone=?, Telemovel=?, Email=?, Website=?, IBAN=?, Ativo=?, Observacoes=?
                    WHERE FornecedorID=?";
            $stmt = bindAndRun($link, $sql, 'sssssssssssssisi',
                [$codigo,$nome,$nif,$morada,$codigoPostal,$localidade,$distrito,$pais,
                 $telefone,$telemovel,$email,$website,$iban,$ativo,$observacoes,$id]);
            jsonOut(['success' => true, 'FornecedorID' => $id]);
        } else {
            $sql = "INSERT INTO tblfornecedores
                        (Codigo,Nome,NIF,Morada,CodigoPostal,Localidade,Distrito,Pais,
                         Telefone,Telemovel,Email,Website,IBAN,Ativo,Observacoes)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
            $stmt = bindAndRun($link, $sql, 'sssssssssssssis',
                [$codigo,$nome,$nif,$morada,$codigoPostal,$localidade,$distrito,$pais,
                 $telefone,$telemovel,$email,$website,$iban,$ativo,$observacoes]);
            jsonOut(['success' => true, 'FornecedorID' => $link->insert_id]);
        }
    }

    case 'toggle_ativo_fornecedor': {
        $id = (int)($_POST['id'] ?? 0);
        $ativo = (int)($_POST['ativo'] ?? 0);
        if (!$id) jsonErr('ID inválido');
        bindAndRun($link, "UPDATE tblfornecedores SET Ativo=? WHERE FornecedorID=?", 'ii', [$ativo, $id]);
        jsonOut(['success' => true]);
    }

    /* ==================== CÓDIGOS EXTERNOS ==================== */

    case 'save_codigo_externo': {
        $codigoId = (int)($_POST['CodigoID'] ?? 0);
        $fornecedorId = (int)($_POST['FornecedorID'] ?? 0);
        $codigoExterno = trim($_POST['CodigoExterno'] ?? '');
        $obs = trim($_POST['Observacoes'] ?? '') ?: null;

        if (!$fornecedorId || $codigoExterno === '') {
            jsonErr('Código Externo é obrigatório.');
        }

        if ($codigoId > 0) {
            $stmt = bindAndRun($link,
                "UPDATE tblfornecedores_codigos SET CodigoExterno=?, Observacoes=? WHERE CodigoID=?",
                'ssi', [$codigoExterno, $obs, $codigoId]);
        } else {
            $stmt = bindAndRun($link,
                "INSERT INTO tblfornecedores_codigos (FornecedorID, CodigoExterno, Observacoes) VALUES (?,?,?)",
                'iss', [$fornecedorId, $codigoExterno, $obs]);
            $codigoId = $link->insert_id;
        }
        jsonOut(['success' => true, 'CodigoID' => $codigoId]);
    }

    /* ==================== CONTACTOS ==================== */

    case 'list_contactos': {
        $fornecedorId = (int)($_GET['fornecedor_id'] ?? 0);
        $stmt = bindAndRun($link,
            "SELECT * FROM tblcontactosfornecedor WHERE FornecedorID=? ORDER BY Principal DESC, Nome",
            'i', [$fornecedorId]);
        $res = $stmt->get_result();
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        jsonOut(['success' => true, 'data' => $rows]);
    }

    case 'save_contacto': {
        $id = (int)($_POST['ContactoID'] ?? 0);
        $fornecedorId = (int)($_POST['FornecedorID'] ?? 0);
        $nome = trim($_POST['Nome'] ?? '');
        $funcao = trim($_POST['Funcao'] ?? '') ?: null;
        $telefone = trim($_POST['Telefone'] ?? '') ?: null;
        $telemovel = trim($_POST['Telemovel'] ?? '') ?: null;
        $email = trim($_POST['Email'] ?? '') ?: null;
        $principal = isset($_POST['Principal']) && $_POST['Principal'] == '1' ? 1 : 0;
        $obs = trim($_POST['Observacoes'] ?? '') ?: null;

        if (!$fornecedorId || $nome === '') jsonErr('Nome do contacto é obrigatório.');

        if ($principal) {
            // garante que só existe um contacto principal por fornecedor
            bindAndRun($link, "UPDATE tblcontactosfornecedor SET Principal=0 WHERE FornecedorID=?", 'i', [$fornecedorId]);
        }

        if ($id > 0) {
            $stmt = $link->prepare("UPDATE tblcontactosfornecedor SET Nome=?, Funcao=?, Telefone=?, Telemovel=?, Email=?, Principal=?, Observacoes=? WHERE ContactoID=?");
            $stmt->bind_param('sssssisi', $nome, $funcao, $telefone, $telemovel, $email, $principal, $obs, $id);
            $stmt->execute();
        } else {
            $stmt = $link->prepare("INSERT INTO tblcontactosfornecedor (FornecedorID, Nome, Funcao, Telefone, Telemovel, Email, Principal, Observacoes) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->bind_param('isssssis', $fornecedorId, $nome, $funcao, $telefone, $telemovel, $email, $principal, $obs);
            $stmt->execute();
            $id = $link->insert_id;
        }
        jsonOut(['success' => true, 'ContactoID' => $id]);
    }

    /* ==================== CERTIFICADOS ==================== */

    case 'list_certificados': {
        $fornecedorId = (int)($_GET['fornecedor_id'] ?? 0);
        $stmt = bindAndRun($link,
            "SELECT * FROM tblcertificadosfornecedor WHERE FornecedorID=? ORDER BY DataValidade DESC",
            'i', [$fornecedorId]);
        $res = $stmt->get_result();
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        jsonOut(['success' => true, 'data' => $rows]);
    }

    case 'save_certificado': {
        $id = (int)($_POST['CertificadoID'] ?? 0);
        $fornecedorId = (int)($_POST['FornecedorID'] ?? 0);
        $tipo = $_POST['Tipo'] ?? '';
        $numero = trim($_POST['NumeroCertificado'] ?? '');
        $entidade = trim($_POST['EntidadeEmissora'] ?? '') ?: null;
        $dataEmissao = $_POST['DataEmissao'] ?? null ?: null;
        $dataValidade = $_POST['DataValidade'] ?? null ?: null;
        $estado = $_POST['Estado'] ?? 'Válido';
        $obs = trim($_POST['Observacoes'] ?? '') ?: null;

        $tiposValidos = ['FSC','PEFC','FSC-CW','PEFC-FM','Outro'];
        $estadosValidos = ['Válido','Expirado','Suspenso','Cancelado'];
        if (!$fornecedorId || $numero === '' || !in_array($tipo, $tiposValidos, true)) {
            jsonErr('Tipo e Número de certificado são obrigatórios.');
        }
        if (!in_array($estado, $estadosValidos, true)) $estado = 'Válido';

        // Upload de ficheiro (opcional)
        $ficheiroNome = $_POST['FicheiroExistente'] ?? null;
        if (!empty($_FILES['Ficheiro']['name'])) {
            $ficheiroNome = uploadFicheiro($_FILES['Ficheiro'], 'cert');
        }

        if ($id > 0) {
            $stmt = $link->prepare("UPDATE tblcertificadosfornecedor SET Tipo=?, NumeroCertificado=?, EntidadeEmissora=?, DataEmissao=?, DataValidade=?, Estado=?, Ficheiro=?, Observacoes=? WHERE CertificadoID=?");
            $stmt->bind_param('ssssssssi', $tipo, $numero, $entidade, $dataEmissao, $dataValidade, $estado, $ficheiroNome, $obs, $id);
            $stmt->execute();
        } else {
            $stmt = $link->prepare("INSERT INTO tblcertificadosfornecedor (FornecedorID, Tipo, NumeroCertificado, EntidadeEmissora, DataEmissao, DataValidade, Estado, Ficheiro, Observacoes) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param('issssssss', $fornecedorId, $tipo, $numero, $entidade, $dataEmissao, $dataValidade, $estado, $ficheiroNome, $obs);
            $stmt->execute();
            $id = $link->insert_id;
        }
        jsonOut(['success' => true, 'CertificadoID' => $id, 'Ficheiro' => $ficheiroNome]);
    }

    /* ==================== PREÇOS ==================== */

    case 'list_precos': {
        $fornecedorId = (int)($_GET['fornecedor_id'] ?? 0);
        $stmt = bindAndRun($link,
            "SELECT * FROM tblprecosfornecedor WHERE FornecedorID=? ORDER BY Ativo DESC, DataInicio DESC",
            'i', [$fornecedorId]);
        $res = $stmt->get_result();
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        jsonOut(['success' => true, 'data' => $rows]);
    }

    case 'save_preco': {
        $id = (int)($_POST['PrecoID'] ?? 0);
        $fornecedorId = (int)($_POST['FornecedorID'] ?? 0);
        $especie = trim($_POST['Especie'] ?? '') ?: null;
        $qualidade = trim($_POST['Qualidade'] ?? '') ?: null;
        $diamMin = $_POST['DiametroMin'] !== '' ? (float)$_POST['DiametroMin'] : null;
        $diamMax = $_POST['DiametroMax'] !== '' ? (float)$_POST['DiametroMax'] : null;
        $compMin = $_POST['ComprimentoMin'] !== '' ? (float)$_POST['ComprimentoMin'] : null;
        $compMax = $_POST['ComprimentoMax'] !== '' ? (float)$_POST['ComprimentoMax'] : null;
        $certificacao = $_POST['Certificacao'] ?? 'Normal';
        $unidade = $_POST['Unidade'] ?? 'm3';
        $preco = (float)($_POST['Preco'] ?? 0);
        $dataInicio = $_POST['DataInicio'] ?? null ?: null;
        $dataFim = $_POST['DataFim'] ?? null ?: null;
        $ativo = isset($_POST['Ativo']) && $_POST['Ativo'] == '1' ? 1 : 0;
        $obs = trim($_POST['Observacoes'] ?? '') ?: null;

        if (!$fornecedorId || $preco <= 0) jsonErr('Preço é obrigatório e deve ser superior a 0.');
        if (!in_array($certificacao, ['Normal','FSC','PEFC'], true)) $certificacao = 'Normal';
        if (!in_array($unidade, ['m3','Ton','Unidade'], true)) $unidade = 'm3';

        if ($id > 0) {
            $stmt = $link->prepare("UPDATE tblprecosfornecedor SET Especie=?, Qualidade=?, DiametroMin=?, DiametroMax=?, ComprimentoMin=?, ComprimentoMax=?, Certificacao=?, Unidade=?, Preco=?, DataInicio=?, DataFim=?, Ativo=?, Observacoes=? WHERE PrecoID=?");
            $stmt->bind_param('ssddddssdssisi',
                $especie, $qualidade, $diamMin, $diamMax, $compMin, $compMax,
                $certificacao, $unidade, $preco, $dataInicio, $dataFim, $ativo, $obs, $id);
            $stmt->execute();
        } else {
            $stmt = $link->prepare("INSERT INTO tblprecosfornecedor (FornecedorID, Especie, Qualidade, DiametroMin, DiametroMax, ComprimentoMin, ComprimentoMax, Certificacao, Unidade, Preco, DataInicio, DataFim, Ativo, Observacoes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param('issddddssdssis', $fornecedorId, $especie, $qualidade, $diamMin, $diamMax, $compMin, $compMax, $certificacao, $unidade, $preco, $dataInicio, $dataFim, $ativo, $obs);
            $stmt->execute();
            $id = $link->insert_id;
        }
        jsonOut(['success' => true, 'PrecoID' => $id]);
    }

    /* ==================== DOCUMENTOS ==================== */

    case 'list_documentos': {
        $fornecedorId = (int)($_GET['fornecedor_id'] ?? 0);
        $stmt = bindAndRun($link,
            "SELECT * FROM tbldocumentosfornecedor WHERE FornecedorID=? ORDER BY DataDocumento DESC",
            'i', [$fornecedorId]);
        $res = $stmt->get_result();
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        jsonOut(['success' => true, 'data' => $rows]);
    }

    case 'save_documento': {
        $id = (int)($_POST['DocumentoID'] ?? 0);
        $fornecedorId = (int)($_POST['FornecedorID'] ?? 0);
        $tipo = trim($_POST['Tipo'] ?? '') ?: null;
        $nomeDocumento = trim($_POST['NomeDocumento'] ?? '') ?: null;
        $dataDocumento = $_POST['DataDocumento'] ?? null ?: null;
        $obs = trim($_POST['Observacoes'] ?? '') ?: null;

        if (!$fornecedorId) jsonErr('Fornecedor inválido.');

        $ficheiroNome = $_POST['FicheiroExistente'] ?? null;
        if (!empty($_FILES['Ficheiro']['name'])) {
            $ficheiroNome = uploadFicheiro($_FILES['Ficheiro'], 'doc');
        }

        if ($id > 0) {
            $stmt = $link->prepare("UPDATE tbldocumentosfornecedor SET Tipo=?, NomeDocumento=?, Ficheiro=?, DataDocumento=?, Observacoes=? WHERE DocumentoID=?");
            $stmt->bind_param('sssssi', $tipo, $nomeDocumento, $ficheiroNome, $dataDocumento, $obs, $id);
            $stmt->execute();
        } else {
            $stmt = $link->prepare("INSERT INTO tbldocumentosfornecedor (FornecedorID, Tipo, NomeDocumento, Ficheiro, DataDocumento, Observacoes) VALUES (?,?,?,?,?,?)");
            $stmt->bind_param('isssss', $fornecedorId, $tipo, $nomeDocumento, $ficheiroNome, $dataDocumento, $obs);
            $stmt->execute();
            $id = $link->insert_id;
        }
        jsonOut(['success' => true, 'DocumentoID' => $id, 'Ficheiro' => $ficheiroNome]);
    }

    default:
        jsonErr('Ação desconhecida: ' . $action, 404);
}

/**
 * Faz upload de um ficheiro para UPLOAD_DIR, devolve o nome guardado em disco.
 */
function uploadFicheiro(array $file, string $prefixo): string {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        jsonErr('Erro no upload do ficheiro (código ' . $file['error'] . ').');
    }
    $extensoesPermitidas = ['pdf','jpg','jpeg','png','doc','docx','xls','xlsx'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $extensoesPermitidas, true)) {
        jsonErr('Tipo de ficheiro não permitido: .' . $ext);
    }
    $nomeFinal = $prefixo . '_' . uniqid() . '.' . $ext;
    $destino = UPLOAD_DIR . $nomeFinal;
    if (!move_uploaded_file($file['tmp_name'], $destino)) {
        jsonErr('Falha ao guardar o ficheiro no servidor.');
    }
    return $nomeFinal;
}