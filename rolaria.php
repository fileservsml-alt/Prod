<?php
require_once __DIR__ . '/config.php';
require_once 'config.php';
checkAuth();

// Ativar exibição de erros para debug
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Verificar se o usuário está logado
if (!isset($_SESSION['username'])) {
    $_SESSION['username'] = 'Sistema';
}

// Configuração de paginação
$registos_por_pagina = isset($_GET['por_pagina']) 
    ? intval($_GET['por_pagina']) 
    : 20;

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

// Nome do "Sistema" usado em tblfornecedores_codigos.Sistema para os códigos de fornecedor (CodForn_doc)
// vindos da tabela de origem "rolaria" (balança). Ajusta este valor ao nome que usares nos registos
// de tblfornecedores_codigos para esta integração.

// Função para mapear texto de certificação para número
function mapearCertificacao($certTexto) {
    $certTexto = strtoupper(trim($certTexto));
    if (strpos($certTexto, 'FSC') !== false) {
        return 2; // FSC
    } elseif (strpos($certTexto, 'PEFC') !== false) {
        return 3; // PEFC
    } else {
        return 1; // Não certificada
    }
}

function criarCredito($link, $rolariaID, $tipoCertificacao, $data, $toneladas, $alegacao, $produtoID = null) {
    
    // Se não for FSC/PEFC (tipo_certificacao = 1), não cria crédito
    if ($tipoCertificacao == 1) {
        error_log("Rolaria ID {$rolariaID}: tipo_certificacao=1 (Não Certificada) - Não gerando créditos");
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
    
    // Procurar fator de conversão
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

// Função para buscar fornecedores (agora a partir da tblfornecedores)
function buscarFornecedores($link) {
    $sql = "SELECT FornecedorID, Codigo, Nome FROM tblfornecedores WHERE Ativo = 1 ORDER BY Nome ASC";
    $result = $link->query($sql);
    $fornecedores = [];
    while ($row = $result->fetch_assoc()) {
        $fornecedores[] = $row;
    }
    return $fornecedores;
}

// Função para buscar espécies ativas (tblespecies) para o dropdown
function buscarEspecies($link) {
    $sql = "SELECT especieID, especie FROM tblespecies WHERE canceled_at IS NULL ORDER BY especie ASC";
    $result = $link->query($sql);
    $especies = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $especies[] = $row;
        }
    }
    return $especies;
}

// Devolve o FornecedorID a partir de um código externo de um sistema de origem
// (usado na importação automática, para ligar o Cod_Forn importado a um fornecedor já cadastrado
// através da tabela tblfornecedores_codigos). Se não encontrar correspondência, devolve null.
function getFornecedorIDPorCodigoExterno($link, $codigoExterno) {
    if (empty($codigoExterno)) return null;
    $stmt = $link->prepare("SELECT FornecedorID FROM tblfornecedores_codigos WHERE CodigoExterno = ?");
    $stmt->bind_param("s", $codigoExterno);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? (int)$row['FornecedorID'] : null;
}

// Devolve Codigo/Nome de um fornecedor a partir do FornecedorID (para sincronizar os campos
// de snapshot Cod_Forn / Fornecedores em tblrolaria sempre que um FornecedorID é gravado)
function getDadosFornecedor($link, $fornecedorId) {
    if (empty($fornecedorId)) return null;
    $stmt = $link->prepare("SELECT Codigo, Nome FROM tblfornecedores WHERE FornecedorID = ?");
    $stmt->bind_param("i", $fornecedorId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Função para buscar documentos com filtro avançado
function buscarDocumentosAvancado($link, $fornecedorId = '', $data_inicio = '', $data_fim = '', $apenas_nao_faturados = true) {
    $where_conditions = ["Estado = 1"];
    $params = [];
    $types = "";
    
    if (!empty($fornecedorId)) {
        $where_conditions[] = "FornecedorID = ?";
        $params[] = (int)$fornecedorId;
        $types .= "i";
    }
    
    if (!empty($data_inicio)) {
        $where_conditions[] = "Data >= ?";
        $params[] = $data_inicio;
        $types .= "s";
    }
    
    if (!empty($data_fim)) {
        $where_conditions[] = "Data <= ?";
        $params[] = $data_fim;
        $types .= "s";
    }
    
    if ($apenas_nao_faturados) {
        $where_conditions[] = "(Fatura IS NULL OR Fatura = '')";
    }
    
    $where_clause = "WHERE " . implode(" AND ", $where_conditions);
    
    $sql = "SELECT ID, Num_Talao, Data, Guia, Produto, Tonelada, Fornecedores, Fatura FROM tblrolaria $where_clause ORDER BY Data ASC, Num_Talao ASC";
    
    if (count($params) > 0) {
        $stmt = $link->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $link->query($sql);
    }
    
    $registos = [];
    while ($row = $result->fetch_assoc()) {
        $registos[] = $row;
    }
    
    return $registos;
}

// Função para importar novos dados
function importarNovosDados($link, $linknet) {
    $importados = 0;
    $erros = [];
    
    try {
        // Verificar conexões
        if (!$link || !$linknet) {
            throw new Exception("Conexão com o banco de dados falhou");
        }
        
        error_log("Iniciando importação - Verificando conexões OK");
        
        $sql = "SELECT 
                    ID, Talao_doc, Data_doc, CodForn_doc, NomeForn_Doc,
                    DescProd_doc, Cert_doc, Guia_doc, Peso_doc, Processado
                FROM rolaria 
                WHERE (Processado IS NULL OR Processado = 0)
                ORDER BY Talao_doc ASC";
        
        error_log("SQL: " . $sql);
        
        $result = $linknet->query($sql);
        
        if (!$result) {
            throw new Exception("Erro na consulta: " . $linknet->error);
        }
        
        $total_encontrados = $result->num_rows;
        error_log("Encontrados {$total_encontrados} registos para importar");
        
        if ($total_encontrados > 0) {
            while ($row = $result->fetch_assoc()) {
                error_log("Processando registo ID: " . $row['ID']);
                
                $num_talao = !empty($row['Talao_doc']) ? intval($row['Talao_doc']) : null;
                $data      = !empty($row['Data_doc'])  ? date('Y-m-d', strtotime($row['Data_doc'])) : null;
                $tonelada_kg = !empty($row['Peso_doc'])  ? floatval($row['Peso_doc']) : null;
                
                // Mapear certificação
                $tipo_certificacao = mapearCertificacao($row['Cert_doc']);
                $cert_texto_original = !empty($row['Cert_doc']) ? $row['Cert_doc'] : '';
                
                // Tentar ligar ao fornecedor já cadastrado através do código externo (CodForn_doc)
                $fornecedorID = getFornecedorIDPorCodigoExterno($link, $row['CodForn_doc']);
                if (!$fornecedorID) {
                    error_log("Talão {$row['Talao_doc']}: sem correspondência em tblfornecedores_codigos para o código '{$row['CodForn_doc']}'. Registo será importado sem FornecedorID.");
                }
                
                // Verificar se o talão já existe
                $check_stmt = $link->prepare("SELECT ID FROM tblrolaria WHERE Num_Talao = ?");
                if (!$check_stmt) {
                    throw new Exception("Erro ao preparar check: " . $link->error);
                }
                
                $check_stmt->bind_param("i", $num_talao);
                $check_stmt->execute();
                $ja_existe = $check_stmt->get_result()->num_rows > 0;
                $check_stmt->close();

                if ($ja_existe) {
                    error_log("Talão {$num_talao} já existe, marcando como processado");
                    $upd = $linknet->prepare("UPDATE rolaria SET Processado = 1 WHERE ID = ?");
                    $upd->bind_param("i", $row['ID']);
                    $upd->execute();
                    $upd->close();
                    continue;
                }

                // Iniciar transação
                $link->begin_transaction();
                $linknet->begin_transaction();

                try {
                    $insert_stmt = $link->prepare("INSERT INTO tblrolaria (
                        Num_Talao, Data, FornecedorID, Cod_Forn, Fornecedores, Produto,
                        Certificacao, Tipo_Certificacao, Tonelada, Guia, Estado, Created_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)");

                    $insert_stmt->bind_param(
                        "isissssisss",
                        $num_talao,
                        $data,
                        $fornecedorID,
                        $row['CodForn_doc'],
                        $row['NomeForn_Doc'],
                        $row['DescProd_doc'],
                        $cert_texto_original,
                        $tipo_certificacao,
                        $tonelada_kg,
                        $row['Guia_doc'],
                        $_SESSION['username']
                    );
                    
                    if (!$insert_stmt->execute()) {
                        throw new Exception("Erro ao inserir Talão {$num_talao}: " . $insert_stmt->error);
                    }
                    
                    $novoId = $insert_stmt->insert_id;
                    $insert_stmt->close();

                    $upd = $linknet->prepare("UPDATE rolaria SET Processado = 1, Processado_em = NOW() WHERE ID = ?");
                    if (!$upd) {
                        throw new Exception("Erro ao preparar update: " . $linknet->error);
                    }
                    
                    $upd->bind_param("i", $row['ID']);
                    
                    if (!$upd->execute()) {
                        throw new Exception("Erro ao marcar Talão {$num_talao} como processado: " . $upd->error);
                    }
                    $upd->close();

                    $link->commit();
                    $linknet->commit();
                    $importados++;
                    error_log("Talão {$num_talao} importado com sucesso!");

                } catch (Exception $e) {
                    $link->rollback();
                    $linknet->rollback();
                    $erros[] = $e->getMessage();
                    error_log("ERRO no talão {$num_talao}: " . $e->getMessage());
                }
            }
        }
        
        return [
            'success'          => true,
            'importados'       => $importados,
            'erros'            => $erros,
            'total_encontrados'=> $total_encontrados
        ];
        
    } catch (Exception $e) {
        error_log("ERRO GERAL na importação: " . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage(), 'importados' => 0];
    }
}

// Função para gerar relatório PDF
function gerarRelatorioPDF($registos, $fornecedor, $data_inicio, $data_fim, $fatura = null) {
    require_once "reports/tfpdf.php";
    
    // Criar PDF em modo paisagem A4
    $pdf = new tFPDF('P', 'mm', 'A4');
    $pdf->AddFont('DejaVu', '', 'DejaVuSansCondensed.ttf', true);
    $pdf->AddFont('DejaVu', 'B', 'DejaVuSansCondensed-Bold.ttf', true);
    $pdf->AddPage();
    
    // Logo (se existir)
    if (file_exists("img/SLamelasLogo.png")) {
        $pdf->Image("img/SLamelasLogo.png", 10, 10, 80);
        $pdf->Ln(25);
    }
    
    // Título
    $pdf->SetFont('DejaVu', 'B', 16);
    $pdf->Cell(0, 10, "Relatório de Cargas", 0, 1, 'C');
    $pdf->SetFont('DejaVu', '', 10);
    $pdf->Cell(0, 6, "Gerado em: " . date('d/m/Y H:i:s'), 0, 1, 'C');
    $pdf->Ln(5);
    
    // Informações do filtro
    $pdf->SetFont('DejaVu', '', 10);
    $pdf->Cell(0, 6, "Fornecedor: " . ($fornecedor ?: 'Todos'), 0, 1, 'L');
    $pdf->Cell(0, 6, "Período: " . ($data_inicio ? date('d/m/Y', strtotime($data_inicio)) : 'Início') . " a " . ($data_fim ? date('d/m/Y', strtotime($data_fim)) : date('d/m/Y')), 0, 1, 'L');
    if ($fatura) {
        $pdf->Cell(0, 6, "Fatura: " . $fatura, 0, 1, 'L');
    }
    $pdf->Ln(5);
    
    // Cabeçalho da tabela
    $pdf->SetFont('DejaVu', 'B', 9);
    $headers = ['Data', 'Talão', 'Guia', 'Produto', 'Peso (kg)'];
    $widths = [40, 30, 40, 30, 40];
    
    // Cor de fundo do cabeçalho
    $pdf->SetFillColor(0, 123, 255);
    $pdf->SetTextColor(255, 255, 255);
    
    for ($i = 0; $i < count($headers); $i++) {
        $pdf->Cell($widths[$i], 8, $headers[$i], 1, 0, 'C', true);
    }
    $pdf->Ln();
    
    // Dados da tabela
    $pdf->SetFont('DejaVu', '', 9);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFillColor(255, 255, 255);
    
    $total_peso = 0;
    $alternar = false;
    
    foreach ($registos as $reg) {
        // Alternar cor das linhas
        if ($alternar) {
            $pdf->SetFillColor(240, 240, 240);
        } else {
            $pdf->SetFillColor(255, 255, 255);
        }
        
        $pdf->Cell($widths[0], 7, date('d/m/Y', strtotime($reg['Data'])), 1, 0, 'C', true);
        $pdf->Cell($widths[1], 7, mb_substr(htmlspecialchars($reg['Num_Talao'] ?? '-'), 0, 30), 1, 0, 'L', true);
        $pdf->Cell($widths[2], 7, mb_substr(htmlspecialchars($reg['Guia'] ?? '-'), 0, 30), 1, 0, 'L', true);
        $pdf->Cell($widths[3], 7, mb_substr(htmlspecialchars($reg['Produto'] ?? '-'), 0, 40), 1, 0, 'L', true);
        $pdf->Cell($widths[4], 7, number_format($reg['Tonelada'], 0, ',', '.') . 'Kg', 1, 0, 'R', true);
        $pdf->Ln();
        
        $total_peso += $reg['Tonelada'];
        $alternar = !$alternar;
    }
    
    // Linha de total
    $pdf->SetFont('DejaVu', 'B', 10);
    $pdf->SetFillColor(220, 220, 220);
    $pdf->Cell(array_sum($widths) - $widths[4], 8, "TOTAL:", 1, 0, 'R', true);
    $pdf->Cell($widths[4], 8, number_format($total_peso, 0, ',', '.') . 'Kg', 1, 0, 'R', true);
    $pdf->Ln();
    
    // Rodapé
    $pdf->Ln(10);
    $pdf->SetFont('DejaVu', '', 8);
    $pdf->SetTextColor(100, 100, 100);
    $pdf->Cell(0, 5, "Página " . $pdf->PageNo(), 0, 1, 'C');
    
    // Retornar o PDF como string
    return $pdf->Output('S', "Relatório-$fornecedor-$data_inicio-$data_fim.pdf");
}

// Função para buscar documentos com paginação
function buscarDocumentos($link, $filtro = '', $estado = '', $pagina = 1, $por_pagina = 50, $fornecedorId = '') {
    $offset = ($pagina - 1) * $por_pagina;
    
    $where_conditions = [];
    $params = [];
    $types = "";
    
    if (!empty($filtro)) {
        $where_conditions[] = "(r.Num_Talao LIKE ? OR f.Nome LIKE ? OR r.Fornecedores LIKE ? OR r.Produto LIKE ? OR r.Guia LIKE ?)";
        $search = "%$filtro%";
        $params = array_merge($params, [$search, $search, $search, $search, $search]);
        $types .= "sssss";
    }
    
    if ($estado !== '' && $estado !== 'todos') {
        $where_conditions[] = "r.Estado = ?";
        $params[] = intval($estado);
        $types .= "i";
    }
    
    if (!empty($fornecedorId)) {
        $where_conditions[] = "r.FornecedorID = ?";
        $params[] = (int)$fornecedorId;
        $types .= "i";
    }
    
    $where_clause = empty($where_conditions) ? "" : "WHERE " . implode(" AND ", $where_conditions);
    
    // Total de registos
    $count_sql = "SELECT COUNT(*) as total FROM tblrolaria r LEFT JOIN tblfornecedores f ON f.FornecedorID = r.FornecedorID $where_clause";
    $total_registos = 0;
    
    if (count($params) > 0) {
        $count_stmt = $link->prepare($count_sql);
        $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_registos = $count_stmt->get_result()->fetch_assoc()['total'];
        $count_stmt->close();
    } else {
        $result = $link->query($count_sql);
        $total_registos = $result->fetch_assoc()['total'];
    }
    
    // Query principal — junta tblfornecedores para mostrar sempre o Código/Nome atuais do fornecedor;
    // os campos r.Cod_Forn / r.Fornecedores ficam como snapshot/fallback para registos ainda sem FornecedorID.
    $sql = "SELECT r.*, f.Codigo AS FornecedorCodigoAtual, f.Nome AS FornecedorNomeAtual
            FROM tblrolaria r
            LEFT JOIN tblfornecedores f ON f.FornecedorID = r.FornecedorID
            $where_clause
            ORDER BY r.Data DESC, r.Num_Talao DESC, r.ID DESC LIMIT ? OFFSET ?";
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
        'total_paginas' => ceil($total_registos / $por_pagina),
        'por_pagina' => $por_pagina
    ];
}

// Buscar fornecedores para o filtro
$fornecedores_list = buscarFornecedores($link);
$especies_list = buscarEspecies($link);

// Processar requisições AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    header('Content-Type: application/json');
    
    if (isset($_POST['action']) && $_POST['action'] === 'importar') {
        $resultado = importarNovosDados($link, $linknet);
        echo json_encode($resultado);
        exit;
    }
    
    // Buscar registos para pesquisa avançada
    if (isset($_POST['action']) && $_POST['action'] === 'buscar_para_avancado') {
        try {
            $fornecedorId = $_POST['fornecedor_id'] ?? '';
            $data_inicio = $_POST['data_inicio'] ?? '';
            $data_fim = $_POST['data_fim'] ?? '';
            $apenas_nao_faturados = isset($_POST['apenas_nao_faturados']) && $_POST['apenas_nao_faturados'] == '1';
            
            $registos = buscarDocumentosAvancado($link, $fornecedorId, $data_inicio, $data_fim, $apenas_nao_faturados);
            
            echo json_encode([
                'success' => true,
                'registos' => $registos,
                'total' => count($registos)
            ]);
            
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // Gerar relatório PDF
    if (isset($_POST['action']) && $_POST['action'] === 'gerar_relatorio') {
        try {
            $ids = $_POST['ids'] ?? [];
            $fornecedorId = $_POST['fornecedor_id'] ?? '';
            $data_inicio = $_POST['data_inicio'] ?? '';
            $data_fim = $_POST['data_fim'] ?? '';
            $fatura = $_POST['fatura'] ?? '';
            
            if (empty($ids)) {
                throw new Exception('Nenhum registo selecionado para o relatório');
            }
            
            $fornecedorNome = '';
            if (!empty($fornecedorId)) {
                $df = getDadosFornecedor($link, (int)$fornecedorId);
                $fornecedorNome = $df ? $df['Nome'] : '';
            }
            
            // Buscar os registos selecionados
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $sql = "SELECT Data, Num_Talao, Guia, Produto, Tonelada FROM tblrolaria WHERE ID IN ($placeholders) ORDER BY Data ASC";
            $stmt = $link->prepare($sql);
            $types = str_repeat('i', count($ids));
            $stmt->bind_param($types, ...$ids);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $registos = [];
            while ($row = $result->fetch_assoc()) {
                $registos[] = $row;
            }
            
            if (empty($registos)) {
                throw new Exception('Nenhum registo encontrado');
            }
            
            // Gerar PDF usando tFPDF
            $pdfContent = gerarRelatorioPDF($registos, $fornecedorNome, $data_inicio, $data_fim, $fatura);
            
            // Retornar o PDF em base64
            echo json_encode([
                'success' => true,
                'pdf_base64' => base64_encode($pdfContent)
            ]);
            
        } catch (Exception $e) {
            error_log("ERRO ao gerar relatório: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    // Calcular resumo para fatura
    if (isset($_POST['action']) && $_POST['action'] === 'calcular_resumo_fatura') {
        try {
            $ids = $_POST['ids'] ?? [];
            
            if (empty($ids)) {
                throw new Exception('Nenhuma carga selecionada');
            }
            
            // Buscar os dados das cargas selecionadas
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $sql = "SELECT ID, Preco_Tonelada, Tonelada 
                    FROM tblrolaria 
                    WHERE ID IN ($placeholders) AND Estado = 1";
            
            $stmt = $link->prepare($sql);
            $types = str_repeat('i', count($ids));
            $stmt->bind_param($types, ...$ids);
            $stmt->execute();
            $result = $stmt->get_result();
            
            // Agrupar por preço
            $grupos = [];
            $totalCargas = 0;
            $pesoTotal = 0;
            $valorTotal = 0;
            
            while ($row = $result->fetch_assoc()) {
                $preco = floatval($row['Preco_Tonelada'] ?? 0);
                $peso = floatval($row['Tonelada'] ?? 0);
                $valor = $preco * ($peso / 1000); // Converter kg para toneladas
                
                if (!isset($grupos[$preco])) {
                    $grupos[$preco] = [
                        'preco' => $preco,
                        'qtd' => 0,
                        'pesoTotal' => 0,
                        'valorTotal' => 0
                    ];
                }
                
                $grupos[$preco]['qtd']++;
                $grupos[$preco]['pesoTotal'] += $peso;
                $grupos[$preco]['valorTotal'] += $valor;
                
                $totalCargas++;
                $pesoTotal += $peso;
                $valorTotal += $valor;
            }
            
            // Ordenar grupos por preço
            ksort($grupos);
            $gruposArray = array_values($grupos);
            
            echo json_encode([
                'success' => true,
                'dados' => [
                    'totalCargas' => $totalCargas,
                    'pesoTotal' => $pesoTotal,
                    'valorTotal' => $valorTotal,
                    'grupos' => $gruposArray
                ]
            ]);
            
        } catch (Exception $e) {
            error_log("ERRO ao calcular resumo: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    // Atualizar fatura em massa
    if (isset($_POST['action']) && $_POST['action'] === 'atualizar_fatura') {
        try {
            $ids = $_POST['ids'] ?? [];
            $fatura = $_POST['fatura'] ?? '';
            $fornecedorId = $_POST['fornecedor_id'] ?? '';
            $data_inicio = $_POST['data_inicio'] ?? '';
            $data_fim = $_POST['data_fim'] ?? '';
            
            if (empty($ids)) {
                throw new Exception('Nenhum registo selecionado');
            }
            
            if (empty($fatura)) {
                throw new Exception('Preencha o número da fatura');
            }
            
            // ATENÇÃO: Garantir que a fatura seja tratada como string
            $fatura = trim((string)$fatura);
            
            // Verificar se os registos ainda estão não faturados
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $check_sql = "SELECT COUNT(*) as total FROM tblrolaria WHERE ID IN ($placeholders) AND (Fatura IS NOT NULL AND Fatura != '')";
            $check_stmt = $link->prepare($check_sql);
            $types = str_repeat('i', count($ids));
            $check_stmt->bind_param($types, ...$ids);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result()->fetch_assoc();
            
            if ($check_result['total'] > 0) {
                throw new Exception('Alguns registos já estão faturados. Remova a fatura primeiro ou selecione apenas não faturados.');
            }
            
            // Atualizar APENAS o campo Fatura (sem data_fatura)
            $sql = "UPDATE tblrolaria SET Fatura = ?, Edited_by = ?, Edited_at = NOW() WHERE ID IN ($placeholders)";
            $stmt = $link->prepare($sql);
            
            $types = 's' . 's' . str_repeat('i', count($ids));
            $params = array_merge([$fatura, $_SESSION['username']], $ids);
            
            $stmt->bind_param($types, ...$params);
            
            if (!$stmt->execute()) {
                throw new Exception('Erro ao atualizar: ' . $stmt->error);
            }
            
            $affectedRows = $stmt->affected_rows;
            
            echo json_encode([
                'success' => true,
                'message' => "$affectedRows carga(s) atualizada(s) com a fatura: $fatura",
                'updated' => $affectedRows
            ]);
            
        } catch (Exception $e) {
            error_log("ERRO ao atualizar fatura: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    if (isset($_POST['action']) && $_POST['action'] === 'create') {
        try {
            // Validar campos obrigatórios
            if (empty($_POST['Num_Talao'])) {
                throw new Exception('Nº Talão é obrigatório');
            }
            
            // Verificar se o talão já existe
            $check = $link->prepare("SELECT ID FROM tblrolaria WHERE Num_Talao = ?");
            $check->bind_param("i", $_POST['Num_Talao']);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                throw new Exception('Nº Talão já existe no sistema');
            }
            
            // Validar e resolver o fornecedor (fonte de verdade: tblfornecedores)
            if (empty($_POST['FornecedorID'])) {
                throw new Exception('Selecione um fornecedor');
            }
            $dadosFornecedor = getDadosFornecedor($link, (int)$_POST['FornecedorID']);
            if (!$dadosFornecedor) {
                throw new Exception('Fornecedor selecionado é inválido');
            }
            // Cod_Forn e Fornecedores ficam sempre sincronizados com tblfornecedores (snapshot histórico)
            $_POST['Cod_Forn'] = $dadosFornecedor['Codigo'];
            $_POST['Fornecedores'] = $dadosFornecedor['Nome'];
            
            // Preparar inserção
            $insertFields = [];
            $params = [];
            $types = "";
            
            $campos = [
                'Num_Talao' => 'i',
                'Data' => 's',
                'FornecedorID' => 'i',
                'Cod_Forn' => 's',
                'Fornecedores' => 's',
                'Produto' => 's',
                'Especie' => 's',
                'Certificacao' => 's',
                'Tipo_Certificacao' => 'i',
                'Perc_Alegacao' => 'i',
                'MCA' => 's',
                'Num_Manifesto' => 's',
                'Tonelada' => 'd',
                'Preco_Tonelada' => 'd',
                'Transp_EUR' => 'd',
                'CMR' => 's',
                'Transportador' => 'i',
                'Observacoes' => 's',
                'Preco_Ton_C_Transporte' => 'd',
                'Total' => 'd',
                'Total_c_transporte' => 'd',
                'Guia' => 's',
                'Data_Guia' => 's',
                'Fatura' => 's',
                'Origem' => 's'
            ];
            
            foreach ($campos as $campo => $tipo) {
                if (isset($_POST[$campo]) && $_POST[$campo] !== '') {
                    $insertFields[] = $campo;
                    $params[] = $_POST[$campo];
                    $types .= $tipo;
                }
            }
            
            // Adicionar campos padrão
            $insertFields[] = 'Estado';
            $params[] = 1;
            $types .= "i";
            
            $insertFields[] = 'Created_by';
            $params[] = $_SESSION['username'];
            $types .= "s";
            
            $insertFields[] = 'Created_at';
            $params[] = date('Y-m-d H:i:s');
            $types .= "s";
            
            $placeholders = implode(', ', array_fill(0, count($insertFields), '?'));
            $fields = implode(', ', $insertFields);
            
            $sql = "INSERT INTO tblrolaria ($fields) VALUES ($placeholders)";
            $stmt = $link->prepare($sql);
            $stmt->bind_param($types, ...$params);
            
            if ($stmt->execute()) {
                $novoId = $stmt->insert_id;
                
                // Criar crédito se for certificado
                if ($_POST['tipo_certificacao'] > 1 && !empty($_POST['Tonelada']) && $_POST['Tonelada'] > 0) {
                    criarCredito(
                        $link,
                        $novoId,
                        $_POST['tipo_certificacao'],
                        $_POST['Data'],
                        intval($_POST['Tonelada']),
                        intval($_POST['Perc_Alegacao'] ?? 0)
                    );
                }
                
                echo json_encode(['success' => true, 'message' => 'registo criado com sucesso!', 'id' => $novoId]);
            } else {
                throw new Exception($stmt->error);
            }
            
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    if (isset($_POST['action']) && $_POST['action'] === 'update') {
        try {
            $id = $_POST['id'];
            
            error_log("=== UPDATE - Dados recebidos ===");
            error_log(print_r($_POST, true));
            
            // Buscar dados atuais ANTES da atualização
            $query_atual = $link->prepare("SELECT Tipo_Certificacao, Perc_Alegacao FROM tblrolaria WHERE ID = ?");
            $query_atual->bind_param("i", $id);
            $query_atual->execute();
            $dados_atual = $query_atual->get_result()->fetch_assoc();
            
            $certificacao_antiga = $dados_atual['Tipo_Certificacao'] ?? 1;
            $alegacao_antiga = $dados_atual['Perc_Alegacao'] ?? 0;
            
            // Se foi enviado um FornecedorID, sincronizar Cod_Forn/Fornecedores a partir de tblfornecedores
            if (!empty($_POST['FornecedorID'])) {
                $dadosFornecedor = getDadosFornecedor($link, (int)$_POST['FornecedorID']);
                if (!$dadosFornecedor) {
                    throw new Exception('Fornecedor selecionado é inválido');
                }
                $_POST['Cod_Forn'] = $dadosFornecedor['Codigo'];
                $_POST['Fornecedores'] = $dadosFornecedor['Nome'];
            }
            
            $updateFields = [];
            $params = [];
            $types = "";
            
            // Mapeamento dos campos do formulário
            $campos = [
                'Num_Talao' => 'i',
                'Data' => 's',
                'FornecedorID' => 'i',
                'Cod_Forn' => 's',
                'Fornecedores' => 's',
                'Produto' => 's',
                'Especie' => 's',
                'Certificacao' => 's',
                'tipo_certificacao' => 'i',  // Nome do campo no POST
                'Perc_Alegacao' => 'i',
                'MCA' => 's',
                'Num_Manifesto' => 's',
                'Tonelada' => 'd',
                'Preco_Tonelada' => 'd',
                'Transp_EUR' => 'd',
                'CMR' => 's',
                'Transportador' => 'i',
                'Observacoes' => 's',
                'Preco_Ton_C_Transporte' => 'd',
                'Total' => 'd',
                'Total_c_transporte' => 'd',
                'Guia' => 's',
                'Data_Guia' => 's',
                'Fatura' => 's',
                'Origem' => 's'
            ];
            
            foreach ($campos as $campo => $tipo) {
                if (isset($_POST[$campo]) && $_POST[$campo] !== '') {
                    // Mapear para o nome correto da coluna no banco
                    $coluna = $campo;
                    if ($campo == 'tipo_certificacao') {
                        $coluna = 'Tipo_Certificacao';
                    }
                    
                    $updateFields[] = "$coluna = ?";
                    $params[] = $_POST[$campo];
                    $types .= $tipo;
                    
                    error_log("Campo: $campo -> Coluna: $coluna = " . $_POST[$campo]);
                }
            }
            
            if (empty($updateFields)) {
                throw new Exception('Nenhum campo para atualizar');
            }
            
            $updateFields[] = "Edited_by = ?";
            $updateFields[] = "Edited_at = NOW()";
            $params[] = $_SESSION['username'];
            $types .= "s";
            
            $params[] = $id;
            $types .= "i";
            
            $sql = "UPDATE tblrolaria SET " . implode(", ", $updateFields) . " WHERE ID = ?";
            error_log("SQL: " . $sql);
            
            $stmt = $link->prepare($sql);
            $stmt->bind_param($types, ...$params);
            
            if ($stmt->execute()) {
                error_log("UPDATE executado. Linhas afetadas: " . $stmt->affected_rows);
                
                // Buscar dados atualizados
                $query = $link->prepare("SELECT Data, Tipo_Certificacao, Tonelada, Perc_Alegacao FROM tblrolaria WHERE ID = ?");
                $query->bind_param("i", $id);
                $query->execute();
                $dados = $query->get_result()->fetch_assoc();
                
                $nova_certificacao = $dados['Tipo_Certificacao'] ?? 1;
                $nova_alegacao = $dados['Perc_Alegacao'] ?? 0;
                
                // Verificar se precisa recriar créditos
                $deve_criar_credito = false;
                
                if ($nova_certificacao > 1) {
                    if ($certificacao_antiga == 1) {
                        $deve_criar_credito = true;
                        error_log("Mudou de NÃO CERTIFICADA para CERTIFICADA");
                    } elseif ($alegacao_antiga != $nova_alegacao) {
                        $deve_criar_credito = true;
                        error_log("Alegação alterada");
                        
                        // Remover créditos antigos
                        $buscar_credito = $link->prepare("SELECT CreditoID FROM tblcreditos WHERE RolariaID = ?");
                        $buscar_credito->bind_param("i", $id);
                        $buscar_credito->execute();
                        $result_credito = $buscar_credito->get_result();
                        
                        if ($credito_antigo = $result_credito->fetch_assoc()) {
                            $delete_movimentos = $link->prepare("DELETE FROM tblmovimentos_credito WHERE CreditoID = ?");
                            $delete_movimentos->bind_param("i", $credito_antigo['CreditoID']);
                            $delete_movimentos->execute();
                            
                            $delete_credito = $link->prepare("DELETE FROM tblcreditos WHERE CreditoID = ?");
                            $delete_credito->bind_param("i", $credito_antigo['CreditoID']);
                            $delete_credito->execute();
                            error_log("Crédito antigo removido");
                        }
                    }
                } else {
                    // Não certificada - remover créditos
                    if ($certificacao_antiga > 1) {
                        $buscar_credito = $link->prepare("SELECT CreditoID FROM tblcreditos WHERE RolariaID = ?");
                        $buscar_credito->bind_param("i", $id);
                        $buscar_credito->execute();
                        $result_credito = $buscar_credito->get_result();
                        
                        if ($credito_antigo = $result_credito->fetch_assoc()) {
                            $delete_movimentos = $link->prepare("DELETE FROM tblmovimentos_credito WHERE CreditoID = ?");
                            $delete_movimentos->bind_param("i", $credito_antigo['CreditoID']);
                            $delete_movimentos->execute();
                            
                            $delete_credito = $link->prepare("DELETE FROM tblcreditos WHERE CreditoID = ?");
                            $delete_credito->bind_param("i", $credito_antigo['CreditoID']);
                            $delete_credito->execute();
                            error_log("Créditos removidos (não certificada)");
                        }
                    }
                }
                
                // Criar novo crédito se necessário
                if ($deve_criar_credito) {
                    criarCredito(
                        $link,
                        $id,
                        $nova_certificacao,
                        $dados['Data'],
                        intval($dados['Tonelada']),
                        $nova_alegacao
                    );
                }
                
                echo json_encode(['success' => true, 'message' => 'Documento atualizado com sucesso!']);
            } else {
                throw new Exception($stmt->error);
            }
        } catch (Exception $e) {
            error_log("ERRO no UPDATE: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        try {
            $id = $_POST['id'];
            
            // Verificar se existe crédito associado
            $check = $link->prepare("SELECT CreditoID FROM tblcreditos WHERE RolariaID = ?");
            $check->bind_param("i", $id);
            $check->execute();
            $hasCredito = $check->get_result()->num_rows > 0;
            
            if ($hasCredito) {
                // Opcional: marcar crédito como cancelado ou remover
                $del = $link->prepare("DELETE FROM tblcreditos WHERE RolariaID = ?");
                $del->bind_param("i", $id);
                $del->execute();
                error_log("Crédito removido para Rolaria ID {$id}");
            }
            
            $stmt = $link->prepare("UPDATE tblrolaria SET Estado = 0, Canceled_by = ?, Canceled_at = NOW() WHERE ID = ?");
            $stmt->bind_param("si", $_SESSION['username'], $id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Documento cancelado com sucesso!']);
            } else {
                throw new Exception($stmt->error);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    if (isset($_POST['action']) && $_POST['action'] === 'reativar') {
        try {
            $id = $_POST['id'];
            
            // Buscar dados para recriar crédito se for certificado
            $query = $link->prepare("SELECT Data, Tipo_Certificacao, Tonelada, Perc_Alegacao FROM tblrolaria WHERE ID = ?");
            $query->bind_param("i", $id);
            $query->execute();
            $dados = $query->get_result()->fetch_assoc();
            
            $stmt = $link->prepare("UPDATE tblrolaria SET Estado = 1, Edited_by = ?, Edited_at = NOW() WHERE ID = ?");
            $stmt->bind_param("si", $_SESSION['username'], $id);
            
            if ($stmt->execute()) {
                // Recriar crédito se for certificado
                if ($dados['Tipo_Certificacao'] > 1) {
                    criarCredito(
                        $link,
                        $id,
                        $dados['Tipo_Certificacao'],
                        $dados['Data'],
                        intval($dados['Tonelada']),
                        intval($dados['Perc_Alegacao'] ?? 0)
                    );
                }
                echo json_encode(['success' => true, 'message' => 'Documento reativado com sucesso!']);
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
$filtro = isset($_GET['search']) ? $_GET['search'] : '';
$estado = isset($_GET['estado']) ? $_GET['estado'] : '1';
$pagina = isset($_GET['pagina']) ? intval($_GET['pagina']) : 1;
$fornecedor_filtro = isset($_GET['fornecedor_id']) ? $_GET['fornecedor_id'] : '';

// Buscar documentos com paginação
$resultado = buscarDocumentos($link, $filtro, $estado, $pagina, $registos_por_pagina, $fornecedor_filtro);
$documentos = $resultado['dados'];
$total_registos = $resultado['total'];
$total_paginas = $resultado['total_paginas'];
$pagina_atual = $resultado['pagina_atual'];
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Rolaria - Importar e Editar</title>
    <style>
        .btn-import {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            border: none;
            color: white;
        }
        .btn-import:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(40,167,69,0.3);
        }
        .modal-lg { max-width: 1200px; }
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
        .badge-active {
            background-color: #28a745;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
        }
        .badge-inactive {
            background-color: #dc3545;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
        }
        .badge-fsc {
            background-color: #1b4332;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
        }
        .badge-pefc {
            background-color: #2d6a4f;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
        }
        .filtro-bar {
            background: var(--superficie);
            padding: 15px;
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
        .info-box {
            background: #e7f3ff;
            border-left: 4px solid #007bff;
            padding: 10px;
            margin-bottom: 20px;
            border-radius: 5px;
        }
        .pagination {
            margin: 20px 0;
        }
        .pagination .page-link {
            padding: 8px 12px;
        }
        .info-registos {
            background: var(--superficie);
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 15px;
            font-size: 14px;
        }
        .page-item.active .page-link {
            background-color: #007bff;
            border-color: #007bff;
        }
        .warning-box {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 10px;
            margin-top: 10px;
            border-radius: 5px;
            font-size: 12px;
        }
        .modal-title i {
            margin-right: 8px;
        }
        .cert-original {
            background-color: var(--superficie-2);
            border-left: 3px solid #6c757d;
            font-size: 12px;
            margin-bottom: 10px;
        }
        
        /* Estilos para a barra de pesquisa avançada */
        .pesquisa-avancada {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px;
            margin-bottom: 20px;
            overflow: hidden;
            transition: all 0.3s ease;
        }
        .pesquisa-avancada-header {
            padding: 15px 20px;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: rgba(0,0,0,0.1);
        }
        .pesquisa-avancada-header:hover {
            background: rgba(0,0,0,0.2);
        }
        .pesquisa-avancada-body {
            padding: 20px;
            background: var(--superficie);
            color: var(--texto);
            border-top: 1px solid var(--borda);
        }
        .toggle-icon {
            transition: transform 0.3s ease;
        }
        .toggle-icon.rotated {
            transform: rotate(180deg);
        }
        .resultado-pesquisa {
            background: var(--superficie);
            border-radius: 10px;
            margin-top: 20px;
            padding: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .resultado-pesquisa table {
            font-size: 12px;
        }
        .btn-pdf {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
            border: none;
            color: white;
        }
        .btn-pdf:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(220,53,69,0.3);
        }
        .row-selector-avancado {
            cursor: pointer;
        }
        .selected-row-avancado {
            background-color: #e7f3ff !important;
        }
        .badge-novo {
            background-color: #ffc107;
            color: #000;
            padding: 4px 8px;
            border-radius: 5px;
            font-size: 11px;
            font-weight: bold;
        }
        tr.linha-novo-registo {
            background-color: #fff9e6 !important;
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
                    <h2><i class="fas fa-truck-loading"></i> Gestão de Rolaria</h2>
                    <p class="text-muted mb-0">Gestão de documentos importados da balança</p>
                </div>
                <div>
                    <?php if (podeVerPrecos()): ?>
                    <button class="btn btn-success btn-lg me-2" id="btnNovoRegisto">
                        <i class="fas fa-plus-circle"></i> Novo Registo
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Barra de Pesquisa Avançada -->
            <?php if (podeVerPrecos()): ?>
            <div class="pesquisa-avancada">
                <div class="pesquisa-avancada-header" id="togglePesquisa">
                    <div>
                        <i class="fas fa-search"></i> <strong>Pesquisa Avançada</strong> - Pesquisar cargas por fornecedor e período
                    </div>
                    <div>
                        <i class="fas fa-chevron-down toggle-icon" id="toggleIcon"></i>
                    </div>
                </div>
                <div class="pesquisa-avancada-body" id="pesquisaBody" style="display: none;">
                    <div class="row">
                        <div class="col-md-4">
                            <label class="form-label"><i class="fas fa-building"></i> Fornecedor</label>
                            <select class="form-select" id="pesq_fornecedor">
                                <option value="">Selecione um fornecedor</option>
                                <?php foreach ($fornecedores_list as $forn): ?>
                                    <option value="<?php echo $forn['FornecedorID']; ?>">
                                        <?php echo htmlspecialchars($forn['Codigo'] . ' - ' . $forn['Nome']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label"><i class="fas fa-calendar-alt"></i> Data Início</label>
                            <input type="date" class="form-control" id="pesq_data_inicio">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label"><i class="fas fa-calendar-alt"></i> Data Fim</label>
                            <input type="date" class="form-control" id="pesq_data_fim">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label"><i class="fas fa-file-invoice"></i> Filtro</label>
                            <select class="form-select" id="pesq_apenas_nao_faturados">
                                <option value="1">Apenas não faturados</option>
                                <option value="0">Todos</option>
                            </select>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-12 text-end">
                            <button class="btn btn-primary" id="btnPesquisar">
                                <i class="fas fa-search"></i> Pesquisar
                            </button>
                            <button class="btn btn-secondary" id="btnLimparPesquisa">
                                <i class="fas fa-eraser"></i> Limpar
                            </button>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Resultados da pesquisa -->
                    <div id="resultadoPesquisa" class="resultado-pesquisa" style="display: none;">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6><i class="fas fa-list"></i> Resultados da Pesquisa</h6>
                            <div>
                                <button class="btn btn-sm btn-pdf me-2" id="btnGerarPDF">
                                    <i class="fas fa-file-pdf"></i> Gerar PDF
                                </button>
                                <button class="btn btn-sm btn-success" id="btnAplicarFatura">
                                    <i class="fas fa-file-invoice"></i> Aplicar Fatura
                                </button>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th><input type="checkbox" id="selectAllAvancado"></th>
                                        <th>Data</th>
                                        <th>Talão</th>
                                        <th>Guia</th>
                                        <th>Produto</th>
                                        <th>Peso (kg)</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody id="resultadoTbody">
                                </tbody>
                            </table>
                        </div>
                        <div class="mt-2 text-muted" id="totalRegistosPesquisa"></div>
                    </div>
                </div>
            </div>
            
            <!-- Filtros normais -->
            <div class="filtro-bar">
                <form method="GET" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Procurar</label>
                        <input type="text" class="form-control" name="search" 
                               placeholder="Nº Talão, Fornecedor, Produto ou Guia..." 
                               value="<?php echo htmlspecialchars($filtro); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Fornecedor</label>
                        <select class="form-select" name="fornecedor_id">
                            <option value="">Todos os fornecedores</option>
                            <?php foreach ($fornecedores_list as $forn): ?>
                                <option value="<?php echo $forn['FornecedorID']; ?>" <?php echo ($fornecedor_filtro !== '' && $fornecedor_filtro == $forn['FornecedorID']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($forn['Codigo'] . ' - ' . $forn['Nome']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Estado</label>
                        <select class="form-select" name="estado">
                            <option value="1" <?php echo $estado == '1' ? 'selected' : ''; ?>>Ativos</option>
                            <option value="0" <?php echo $estado == '0' ? 'selected' : ''; ?>>Inativos</option>
                            <option value="todos" <?php echo $estado == 'todos' ? 'selected' : ''; ?>>Todos</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-search"></i> Procurar
                        </button>
                    </div>
                    <div class="col-md-1 d-flex align-items-end">
                        <a href="?estado=1&pagina=1" class="btn btn-secondary w-100" title="Limpar">
                            <i class="fas fa-sync"></i>
                        </a>
                    </div>
                </form>
            </div>
            
            <!-- Informação de registos -->
            <div class="info-registos d-flex justify-content-between align-items-center">
                <div>
                    <i class="fas fa-chart-line"></i> 
                    Total de registos: <strong><?php echo number_format($total_registos, 0, ',', '.'); ?></strong>
                    <?php if ($total_registos > 0): ?>
                        | Mostrando página <strong><?php echo $pagina_atual; ?></strong> de <strong><?php echo $total_paginas; ?></strong>
                        | <strong><?php echo $registos_por_pagina; ?></strong> registos por página
                    <?php endif; ?>
                </div>
                <div>
                    <select id="porPagina" class="form-select form-select-sm" style="width: auto; display: inline-block;">
                        <option value="20" <?php echo $registos_por_pagina == 20 ? 'selected' : ''; ?>>20 por página</option>
                        <option value="50" <?php echo $registos_por_pagina == 50 ? 'selected' : ''; ?>>50 por página</option>
                        <option value="100" <?php echo $registos_por_pagina == 100 ? 'selected' : ''; ?>>100 por página</option>
                        <option value="200" <?php echo $registos_por_pagina == 200 ? 'selected' : ''; ?>>200 por página</option>
                    </select>
                </div>
            </div>
            
            <!-- Tabela de Dados -->
            <div class="table-container">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Nº Talão</th>
                                <th>Data</th>
                                <th>Cód. Forn</th>
                                <th>Fornecedor</th>
                                <th>Produto</th>
                                <th>Espécie</th>
                                <th>Certificação Original</th>
                                <th>Tipo Certificação</th>
                                <th>% Alegação</th>
                                <th>Guia</th>
                                <th>Peso</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($documentos && $documentos->num_rows > 0): ?>
                                <?php while ($row = $documentos->fetch_assoc()): ?>
                                    <?php $eh_novo = empty($row['Num_Manifesto']); ?>
                                    <tr class="<?php echo $eh_novo ? 'linha-novo-registo' : ''; ?>">
                                        <td><strong><?php echo htmlspecialchars($row['Num_Talao']); ?></strong></td>
                                        <td><?php echo $row['Data'] ? date('d/m/Y', strtotime($row['Data'])) : '-'; ?></td>
                                        <td><?php echo htmlspecialchars($row['FornecedorCodigoAtual'] ?? $row['Cod_Forn']); ?></td>
                                        <td><?php echo htmlspecialchars($row['FornecedorNomeAtual'] ?? $row['Fornecedores']); ?>
                                            <?php if (empty($row['FornecedorID'])): ?>
                                                <span class="badge bg-warning text-dark" title="Registo antigo, ainda sem fornecedor associado (FornecedorID)">
                                                    <i class="fas fa-link-slash"></i> não ligado
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['Produto']); ?></td>
                                        <td><i><?php echo htmlspecialchars($row['Especie']); ?></i></td>
                                        <td>
                                            <?php 
                                            $cert_original = $row['Certificacao'] ?? '-';
                                            echo htmlspecialchars($cert_original);
                                            ?>
                                        </td>
                                        <td>
                                            <?php 
                                            $tipo_cert = $row['Tipo_Certificacao'] ?? 1;
                                            if ($tipo_cert == 1): ?>
                                                <span class="badge-inactive"><i class="fas fa-times-circle"></i> Não Certificada</span>
                                            <?php elseif ($tipo_cert == 2): ?>
                                                <span class="badge-fsc"><i class="fas fa-certificate"></i> FSC</span>
                                            <?php elseif ($tipo_cert == 3): ?>
                                                <span class="badge-pefc"><i class="fas fa-certificate"></i> PEFC</span>
                                            <?php else: ?>
                                                <span class="badge-secondary">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php 
                                            $alegacao = $row['Perc_Alegacao'] ?? 0;
                                            if ($tipo_cert > 1 && $alegacao > 0): ?>
                                                <span class="badge" style="background-color: #17a2b8;"><?php echo $alegacao; ?>%</span>
                                            <?php elseif ($tipo_cert > 1 && $alegacao == 0): ?>
                                                <span class="badge" style="background-color: #6c757d;">0% (Controlado)</span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['Guia']); ?></td>
                                        <td class="text-end"><?php echo number_format($row['Tonelada'], 0, ',', '.'); ?> kg</td>
                                        <td>
                                            <button class="btn btn-sm btn-primary btn-edit" data-id="<?php echo $row['ID']; ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <?php if ($row['Estado'] == 1): ?>
                                                <button class="btn btn-sm btn-danger btn-delete" data-id="<?php echo $row['ID']; ?>">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-success btn-reativar" data-id="<?php echo $row['ID']; ?>">
                                                    <i class="fas fa-undo"></i>
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="13" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-2x"></i><br>
                                        Nenhum documento encontrado.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Paginação -->
            <?php
            $qs_base = 'search=' . urlencode($filtro) . '&estado=' . $estado . '&fornecedor_id=' . urlencode($fornecedor_filtro);
            ?>
            <?php if ($total_paginas > 1): ?>
            <nav aria-label="Navegação de páginas">
                <ul class="pagination justify-content-center">
                    <li class="page-item <?php echo $pagina_atual == 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?<?php echo $qs_base; ?>&pagina=1">
                            <i class="fas fa-angle-double-left"></i>
                        </a>
                    </li>
                    
                    <li class="page-item <?php echo $pagina_atual == 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?<?php echo $qs_base; ?>&pagina=<?php echo $pagina_atual - 1; ?>">
                            <i class="fas fa-angle-left"></i>
                        </a>
                    </li>
                    
                    <?php
                    $inicio = max(1, $pagina_atual - 2);
                    $fim = min($total_paginas, $pagina_atual + 2);
                    
                    if ($inicio > 1) {
                        echo '<li class="page-item"><a class="page-link" href="?' . $qs_base . '&pagina=1">1</a></li>';
                        if ($inicio > 2) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                    }
                    
                    for ($i = $inicio; $i <= $fim; $i++) {
                        $active = $i == $pagina_atual ? 'active' : '';
                        echo '<li class="page-item ' . $active . '">
                                <a class="page-link" href="?' . $qs_base . '&pagina=' . $i . '">' . $i . '</a>
                              </li>';
                    }
                    
                    if ($fim < $total_paginas) {
                        if ($fim < $total_paginas - 1) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                        echo '<li class="page-item"><a class="page-link" href="?' . $qs_base . '&pagina=' . $total_paginas . '">' . $total_paginas . '</a></li>';
                    }
                    ?>
                    
                    <li class="page-item <?php echo $pagina_atual == $total_paginas ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?<?php echo $qs_base; ?>&pagina=<?php echo $pagina_atual + 1; ?>">
                            <i class="fas fa-angle-right"></i>
                        </a>
                    </li>
                    
                    <li class="page-item <?php echo $pagina_atual == $total_paginas ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?<?php echo $qs_base; ?>&pagina=<?php echo $total_paginas; ?>">
                            <i class="fas fa-angle-double-right"></i>
                        </a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal para Aplicar Fatura -->
    <div class="modal fade" id="faturaModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-file-invoice"></i> Aplicar Fatura</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <!-- Resumo da fatura -->
                    <div class="card mb-3">
                        <div class="card-header bg-light">
                            <strong><i class="fas fa-chart-bar"></i> Resumo da Fatura</strong>
                        </div>
                        <div class="card-body">
                            <div class="row mb-3">
                                <div class="col-md-4">
                                    <div class="bg-info text-white p-3 rounded text-center">
                                        <h6 class="mb-0">Total de Cargas</h6>
                                        <h3 class="mb-0" id="resumoTotalCargas">0</h3>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="bg-primary text-white p-3 rounded text-center">
                                        <h6 class="mb-0">Peso Total</h6>
                                        <h3 class="mb-0" id="resumoPesoTotal">0 kg</h3>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="bg-success text-white p-3 rounded text-center">
                                        <h6 class="mb-0">Valor Total</h6>
                                        <h3 class="mb-0" id="resumoValorTotal">€ 0,00</h3>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Tabela agrupada por preço -->
                            <div class="table-responsive mt-3">
                                <table class="table table-sm table-striped table-hover" id="tabelaResumoFatura">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>Preço/Tonelada (€)</th>
                                            <th class="text-center">Qtd. Cargas</th>
                                            <th class="text-end">Peso Total (kg)</th>
                                            <th class="text-end">Valor Total (€)</th>
                                        </tr>
                                    </thead>
                                    <tbody id="corpoResumoFatura">
                                        <!-- Será preenchido via JavaScript -->
                                    </tbody>
                                    <tfoot class="table-light fw-bold">
                                        <tr>
                                            <td>TOTAL</td>
                                            <td class="text-center" id="footerTotalCargas">0</td>
                                            <td class="text-end" id="footerPesoTotal">0 kg</td>
                                            <td class="text-end" id="footerValorTotal">€ 0,00</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Campos da fatura -->
                    <div class="row">
                        <div class="col-md-12">
                            <div class="mb-3">
                                <label class="form-label">Número da Fatura *</label>
                                <input type="text" class="form-control" id="modalFatura" placeholder="Ex: FT-2024/001 ou 1110810317">
                                <small class="text-muted">Digite o número da fatura conforme o documento</small>
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> Serão atualizados <strong id="modalTotalSelecionados">0</strong> registos.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-success" id="confirmarFatura">
                        <i class="fas fa-check"></i> Aplicar Fatura
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de Edição -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-edit"></i> Editar Documento - Rolaria</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="editForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="id" id="edit_id">
                        
                        <div class="row">
                            <!-- Coluna 1 -->
                            <div class="col-md-4">
                                <div class="form-section">
                                    <h6><i class="fas fa-file-alt"></i> Dados Principais</h6>
                                    <div class="mb-2">
                                        <label class="form-label">Nº Talão *</label>
                                        <input type="number" class="form-control" name="Num_Talao" id="edit_Num_Talao" required>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Data</label>
                                        <input type="date" class="form-control" name="Data" id="edit_Data">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Fornecedor *</label>
                                        <select class="form-control" name="FornecedorID" id="edit_FornecedorID" required>
                                            <option value="">-- Selecionar fornecedor --</option>
                                            <?php foreach ($fornecedores_list as $forn): ?>
                                                <option value="<?php echo $forn['FornecedorID']; ?>">
                                                    <?php echo htmlspecialchars($forn['Codigo'] . ' - ' . $forn['Nome']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="text-muted">Código e nome vêm sempre da ficha do fornecedor</small>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Produto</label>
                                        <input type="text" class="form-control" name="Produto" id="edit_Produto">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Espécie</label>
                                        <select class="form-select" name="Especie" id="edit_Especie">
                                            <option value="">-- Selecionar espécie --</option>
                                            <?php foreach ($especies_list as $esp): ?>
                                                <option value="<?php echo htmlspecialchars($esp['especie']); ?>">
                                                    <?php echo htmlspecialchars($esp['especie']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Coluna 2 -->
                            <div class="col-md-4">
                                <div class="form-section">
                                    <h6><i class="fas fa-certificate"></i> Certificação</h6>
                                    <div class="mb-2 cert-original">
                                        <label class="form-label">Certificação Original (Importada)</label>
                                        <input type="text" class="form-control" name="certificacao" id="edit_certificacao" readonly style="background-color: #e9ecef;">
                                        <small class="text-muted">Valor original importado da balança</small>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Tipo de Certificação *</label>
                                        <select class="form-control" name="tipo_certificacao" id="edit_tipo_certificacao" required>
                                            <option value="1">Não Certificada</option>
                                            <option value="2">FSC</option>
                                            <option value="3">PEFC</option>
                                        </select>
                                        <small class="text-muted">Define se o produto gera créditos</small>
                                    </div>
                                    <div class="mb-2" id="alegacaoContainer">
                                        <label class="form-label">% Alegação</label>
                                        <input type="number" step="1" min="0" max="100" class="form-control" name="Perc_Alegacao" id="edit_Perc_Alegacao" value="0">
                                        <small class="text-muted" id="alegacaoHelp">Percentagem de material certificado (0% = 100% Controlado, 100% = Totalmente Certificado)</small>
                                    </div>
                                    <div class="mb-2" id="previewCredito" style="display: none;">
                                        <div class="warning-box">
                                            <div id="previewText"></div>
                                        </div>
                                    </div>
                                </div>
                                <?php if (podeVerPrecos()): ?>
                                <div class="form-section mt-3">
                                    <h6><i class="fas fa-calculator"></i> Valores e Custos</h6>
                                    <div class="mb-2">
                                        <label class="form-label">Peso (Kg)</label>
                                        <input type="number" step="1" class="form-control" name="Tonelada" id="edit_Tonelada">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Preço Tonelada (€)</label>
                                        <input type="number" step="0.01" class="form-control" name="Preco_Tonelada" id="edit_Preco_Tonelada">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Transp. €</label>
                                        <input type="number" step="0.01" class="form-control" name="Transp_EUR" id="edit_Transp_EUR">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Preço Ton C/ Transporte (€)</label>
                                        <input type="number" step="0.01" class="form-control" name="Preco_Ton_C_Transporte" readonly id="edit_Preco_Ton_C_Transporte">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Total (€)</label>
                                        <input type="number" step="0.01" class="form-control" name="Total" readonly id="edit_Total">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Total c/ transporte (€)</label>
                                        <input type="number" step="0.01" class="form-control" name="Total_c_transporte" readonly id="edit_Total_c_transporte">
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                            <!-- Coluna 3 -->
                            <div class="col-md-4">
                                <div class="form-section">
                                    <h6><i class="fas fa-truck"></i> Transporte e Documentação</h6>
                                    <div class="mb-2">
                                        <label class="form-label">CMR</label>
                                        <input type="text" class="form-control" name="CMR" id="edit_CMR">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Transportador</label>
                                        <input type="number" class="form-control" name="Transportador" id="edit_Transportador">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">MCA</label>
                                        <input type="text" class="form-control" name="MCA" id="edit_MCA">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Nº Manifesto</label>
                                        <input type="text" class="form-control" name="Num_Manifesto" id="edit_Num_Manifesto">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Guia</label>
                                        <input type="text" class="form-control" name="Guia" id="edit_Guia">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Data Guia</label>
                                        <input type="date" class="form-control" name="Data_Guia" id="edit_Data_Guia">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Fatura</label>
                                        <input type="text" class="form-control" name="Fatura" id="edit_Fatura">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Origem</label>
                                        <input type="text" class="form-control" name="Origem" id="edit_Origem">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Observações</label>
                                        <textarea class="form-control" name="Observacoes" id="edit_Observacoes" rows="2"></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <?php if (podeVerPrecos()): ?>
                        <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="toast-container"></div>
    <div class="loading"><div class="spinner-border text-primary" style="width: 3rem; height: 3rem;"></div></div>

    <script>
    let selectedIds = [];
    let currentFornecedor = '';
    let currentDataInicio = '';
    let currentDataFim = '';
    
    function showToast(title, message, type = 'success') {
        const toastHtml = `
            <div class="toast align-items-center text-white bg-${type === 'success' ? 'success' : type === 'danger' ? 'danger' : 'warning'} border-0 show" role="alert">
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
        setTimeout(() => {
            toast.fadeOut(() => toast.remove());
        }, 5000);
    }
    
    // Toggle da pesquisa avançada
    $('#togglePesquisa').click(function() {
        $('#pesquisaBody').slideToggle(300);
        $('#toggleIcon').toggleClass('rotated');
    });
    
    // Função para calcular e mostrar o resumo da fatura
    function calcularResumoFatura(ids) {
        if (!ids || ids.length === 0) {
            $('#corpoResumoFatura').html('<tr><td colspan="4" class="text-center text-muted">Nenhuma carga selecionada</td></tr>');
            $('#resumoTotalCargas').text('0');
            $('#resumoPesoTotal').text('0 kg');
            $('#resumoValorTotal').text('€ 0,00');
            $('#footerTotalCargas').text('0');
            $('#footerPesoTotal').text('0 kg');
            $('#footerValorTotal').text('€ 0,00');
            return;
        }

        $('.loading').show();

        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: {
                action: 'calcular_resumo_fatura',
                ids: ids
            },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function(response) {
                $('.loading').hide();
                
                if (response.success) {
                    const dados = response.dados;
                    const grupos = dados.grupos;
                    
                    // Atualizar totais do cabeçalho
                    $('#resumoTotalCargas').text(dados.totalCargas);
                    $('#resumoPesoTotal').text(dados.pesoTotal.toLocaleString('pt-PT') + ' kg');
                    $('#resumoValorTotal').text('€ ' + dados.valorTotal.toFixed(2).replace('.', ','));
                    
                    // Preencher tabela de resumo
                    let html = '';
                    grupos.forEach(function(grupo) {
                        html += `
                            <tr>
                                <td>€ ${grupo.preco.toFixed(2).replace('.', ',')}</td>
                                <td class="text-center">${grupo.qtd}</td>
                                <td class="text-end">${grupo.pesoTotal.toLocaleString('pt-PT')} kg</td>
                                <td class="text-end">€ ${grupo.valorTotal.toFixed(2).replace('.', ',')}</td>
                            </tr>
                        `;
                    });
                    
                    $('#corpoResumoFatura').html(html || '<tr><td colspan="4" class="text-center text-muted">Nenhum dado disponível</td></tr>');
                    
                    // Atualizar rodapé
                    $('#footerTotalCargas').text(dados.totalCargas);
                    $('#footerPesoTotal').text(dados.pesoTotal.toLocaleString('pt-PT') + ' kg');
                    $('#footerValorTotal').text('€ ' + dados.valorTotal.toFixed(2).replace('.', ','));
                    
                } else {
                    showToast('Erro!', response.message || 'Erro ao calcular resumo', 'danger');
                }
            },
            error: function() {
                $('.loading').hide();
                showToast('Erro!', 'Erro ao calcular resumo da fatura', 'danger');
            }
        });
    }

    // Função para calcular pré-visualização dos créditos
    function calcularPreviewCreditos() {
        const certificacao = $('#edit_tipo_certificacao').val();
        const alegacao = parseInt($('#edit_Perc_Alegacao').val()) || 0;
        const toneladas = parseFloat($('#edit_Tonelada').val()) || 0;
        
        if (certificacao > 1 && toneladas > 0) {
            const data = $('#edit_Data').val();
            if (data) {
                $.ajax({
                    url: 'get_fator_conversao.php',
                    method: 'GET',
                    data: { 
                        data: data, 
                        toneladas: toneladas, 
                        alegacao: alegacao 
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            var previewHtml = `
                                <small>
                                    <strong>📊 Pré-visualização dos Créditos:</strong><br><br>
                                    <strong>Madeira:</strong> ${response.madeiraCert.toFixed(3)} m³ Cert | ${response.madeiraCont.toFixed(3)} m³ Cont<br>
                                    <strong>Serrim:</strong> ${response.serrimCert.toFixed(3)} m³ Cert | ${response.serrimCont.toFixed(3)} m³ Cont<br>
                                    <strong>Estilha:</strong> ${response.estilhaCert.toFixed(3)} m³ Cert | ${response.estilhaCont.toFixed(3)} m³ Cont<br>
                                    <strong>Casca:</strong> ${response.cascaCert.toFixed(3)} m³ Cert | ${response.cascaCont.toFixed(3)} m³ Cont<br>
                                </small>
                            `;
                            $('#previewText').html(previewHtml);
                            $('#previewCredito').show();
                        } else {
                            $('#previewCredito').hide();
                            console.log('Erro no preview:', response.message);
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Erro ao buscar fator de conversão:', error);
                        $('#previewCredito').hide();
                    }
                });
            }
        } else {
            $('#previewCredito').hide();
        }
    }
    
    // Mostrar/esconder campo de alegação baseado na certificação
    function toggleAlegacao() {
        const certificacao = $('#edit_tipo_certificacao').val();
        if (certificacao == 1) {
            $('#alegacaoContainer').hide();
            $('#edit_Perc_Alegacao').val(0);
            $('#previewCredito').hide();
        } else {
            $('#alegacaoContainer').show();
            calcularPreviewCreditos();
        }
    }
    
    // Define a espécie no dropdown. Se o valor do registo (antigo/texto livre) não existir
    // na lista atual, acrescenta-o temporariamente para não perder o valor ao gravar.
    function setEspecie(valor) {
        const $sel = $('#edit_Especie');
        $sel.find('option[data-temp="1"]').remove();
        valor = valor || '';
        if (valor !== '' && $sel.find('option').filter(function() { return $(this).val() === valor; }).length === 0) {
            $sel.append($('<option>', { value: valor, text: valor + ' (fora da lista)', 'data-temp': '1' }));
        }
        $sel.val(valor);
    }

    // Função para limpar o modal para novo registo
    function limparModalNovo() {
        $('#edit_id').val('');
        $('#edit_Num_Talao').val('');
        $('#edit_Data').val('');
        $('#edit_FornecedorID').val('');
        $('#edit_Produto').val('');
        setEspecie('');
        $('#edit_certificacao').val('');
        $('#edit_tipo_certificacao').val('1');
        $('#edit_Perc_Alegacao').val('0');
        $('#edit_MCA').val('');
        $('#edit_Num_Manifesto').val('');
        $('#edit_Tonelada').val('');
        $('#edit_Preco_Tonelada').val('');
        $('#edit_Transp_EUR').val('');
        $('#edit_Preco_Ton_C_Transporte').val('');
        $('#edit_Total').val('');
        $('#edit_Total_c_transporte').val('');
        $('#edit_CMR').val('');
        $('#edit_Transportador').val('');
        $('#edit_Observacoes').val('');
        $('#edit_Guia').val('');
        $('#edit_Data_Guia').val('');
        $('#edit_Fatura').val('');
        $('#edit_Origem').val('');
        
        $('#previewCredito').hide();
        toggleAlegacao();
        $('#editModal .modal-title').html('<i class="fas fa-plus-circle"></i> Novo Documento - Rolaria');
    }
    
    function restaurarTituloModal() {
        $('#editModal .modal-title').html('<i class="fas fa-edit"></i> Editar Documento - Rolaria');
    }
    
    function calcularValoresFinanceiros() {
        const precoTonelada = parseFloat($('#edit_Preco_Tonelada').val()) || 0;
        const transporteEuro = parseFloat($('#edit_Transp_EUR').val()) || 0;
        const pesoKg = parseFloat($('#edit_Tonelada').val()) || 0;
        
        const precoTonComTransporte = precoTonelada + transporteEuro;
        const total = precoTonelada * (pesoKg / 1000);
        const totalComTransporte = precoTonComTransporte * (pesoKg / 1000);
        
        $('#edit_Preco_Ton_C_Transporte').val(precoTonComTransporte.toFixed(2));
        $('#edit_Total').val(total.toFixed(2));
        $('#edit_Total_c_transporte').val(totalComTransporte.toFixed(2));
    }
    
    function initCalculosFinanceiros() {
        $('#edit_Preco_Tonelada, #edit_Transp_EUR, #edit_Tonelada').on('input change', function() {
            calcularValoresFinanceiros();
        });
    }
    
    // Pesquisar registos
    $('#btnPesquisar').click(function() {
        const fornecedor = $('#pesq_fornecedor').val();
        const dataInicio = $('#pesq_data_inicio').val();
        const dataFim = $('#pesq_data_fim').val();
        const apenasNaoFaturados = $('#pesq_apenas_nao_faturados').val();
        
        if (!fornecedor) {
            showToast('Aviso!', 'Selecione um fornecedor', 'warning');
            return;
        }
        
        currentFornecedor = fornecedor;
        currentDataInicio = dataInicio;
        currentDataFim = dataFim;
        
        $('.loading').show();
        
        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: {
                action: 'buscar_para_avancado',
                fornecedor_id: fornecedor,
                data_inicio: dataInicio,
                data_fim: dataFim,
                apenas_nao_faturados: apenasNaoFaturados
            },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function(response) {
                $('.loading').hide();
                
                if (response.success) {
                    const registos = response.registos;
                    $('#resultadoTbody').empty();
                    
                    if (registos.length > 0) {
                        registos.forEach(reg => {
                            const temFatura = reg.Fatura && reg.Fatura !== '';
                            $('#resultadoTbody').append(`
                                <tr data-id="${reg.ID}" class="${temFatura ? 'text-muted' : ''}">
                                    <td><input type="checkbox" class="row-selector-avancado" value="${reg.ID}" ${temFatura ? 'disabled' : ''}></td>
                                    <td>${reg.Data ? new Date(reg.Data).toLocaleDateString('pt-PT') : '-'}</td>
                                    <td>${reg.Num_Talao || '-'}</td>
                                    <td>${reg.Guia || '-'}</td>
                                    <td>${reg.Produto || '-'}</td>
                                    <td class="text-end">${Number(reg.Tonelada).toLocaleString('pt-PT')} kg</td>
                                    <td>${temFatura ? '<span class="badge bg-success">Faturado</span>' : '<span class="badge bg-warning">Por Faturar</span>'}</td>
                                </tr>
                            `);
                        });
                        
                        $('#totalRegistosPesquisa').text(`Total: ${registos.length} registos encontrados.`);
                        $('#resultadoPesquisa').show();
                    } else {
                        $('#resultadoTbody').html('<tr><td colspan="6" class="text-center">Nenhum registo encontrado</td></tr>');
                        $('#totalRegistosPesquisa').text('Total: 0 registos');
                        $('#resultadoPesquisa').show();
                    }
                    
                    // Bind dos eventos de seleção
                    bindSelecaoAvancada();
                } else {
                    showToast('Erro!', response.message, 'danger');
                }
            },
            error: function() {
                $('.loading').hide();
                showToast('Erro!', 'Erro ao buscar registos', 'danger');
            }
        });
    });
    
    // Bind dos eventos de seleção na pesquisa avançada
    function bindSelecaoAvancada() {
        $('#selectAllAvancado').off('change').on('change', function() {
            const isChecked = $(this).prop('checked');
            $('.row-selector-avancado:not(:disabled)').prop('checked', isChecked);
            updateSelectedIds();
        });
        
        $('.row-selector-avancado').off('change').on('change', function() {
            updateSelectedIds();
        });
    }
    
    function updateSelectedIds() {
        selectedIds = [];
        $('.row-selector-avancado:checked').each(function() {
            selectedIds.push($(this).val());
        });
        $('#modalTotalSelecionados').text(selectedIds.length);
    }
    
    // Limpar pesquisa
    $('#btnLimparPesquisa').click(function() {
        $('#pesq_fornecedor').val('');
        $('#pesq_data_inicio').val('');
        $('#pesq_data_fim').val('');
        $('#pesq_apenas_nao_faturados').val('1');
        $('#resultadoPesquisa').hide();
        selectedIds = [];
    });
    
    // Gerar PDF
    $('#btnGerarPDF').click(function() {
        if (selectedIds.length === 0) {
            showToast('Aviso!', 'Selecione pelo menos um registo para o relatório', 'warning');
            return;
        }
        
        $('.loading').show();
        
        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: {
                action: 'gerar_relatorio',
                ids: selectedIds,
                fornecedor_id: currentFornecedor,
                data_inicio: currentDataInicio,
                data_fim: currentDataFim
            },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function(response) {
                $('.loading').hide();
                
                if (response.success) {
                    // Criar link para download do PDF
                    const link = document.createElement('a');
                    link.href = 'data:application/pdf;base64,' + response.pdf_base64;
                    link.download = `relatorio_cargas_${currentFornecedor}_${new Date().toISOString().slice(0,19)}.pdf`;
                    link.click();
                    showToast('Sucesso!', 'Relatório PDF gerado com sucesso', 'success');
                } else {
                    showToast('Erro!', response.message, 'danger');
                }
            },
            error: function() {
                $('.loading').hide();
                showToast('Erro!', 'Erro ao gerar relatório', 'danger');
            }
        });
    });
    
    // Botão para abrir o modal de fatura
    $('#btnAplicarFatura').click(function() {
        if (selectedIds.length === 0) {
            showToast('Aviso!', 'Selecione pelo menos um registo para aplicar a fatura', 'warning');
            return;
        }
        
        $('#modalTotalSelecionados').text(selectedIds.length);
        $('#modalFatura').val('');
        
        // Calcular e mostrar o resumo antes de abrir o modal
        calcularResumoFatura(selectedIds);
        
        $('#faturaModal').modal('show');
    });

    // Confirmar aplicação da fatura
    $('#confirmarFatura').click(function() {
        const fatura = $('#modalFatura').val().trim();
        // REMOVER ESTA LINHA: const dataFatura = $('#modalDataFatura').val();
        
        if (!fatura) {
            showToast('Aviso!', 'Digite o número da fatura', 'warning');
            return;
        }
        
        $('.loading').show();
        $('#faturaModal').modal('hide');
        
        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: {
                action: 'atualizar_fatura',
                ids: selectedIds,
                fatura: fatura,
                fornecedor_id: currentFornecedor,
                data_inicio: currentDataInicio,
                data_fim: currentDataFim
            },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function(response) {
                $('.loading').hide();
                
                if (response.success) {
                    showToast('Sucesso!', response.message, 'success');
                    selectedIds = [];
                    $('#btnPesquisar').click();
                } else {
                    showToast('Erro!', response.message, 'danger');
                }
            },
            error: function() {
                $('.loading').hide();
                showToast('Erro!', 'Erro ao aplicar fatura', 'danger');
            }
        });
    });
    
    $(document).ready(function() {
        initCalculosFinanceiros();
        
        // Mudar quantidade de registos por página
        $('#porPagina').change(function() {
            var porPagina = $(this).val();
            var url = new URL(window.location.href);
            url.searchParams.set('por_pagina', porPagina);
            url.searchParams.set('pagina', 1);
            window.location.href = url.toString();
        });
        
        // Botão Novo registo
        $('#btnNovoRegisto').click(function() {
            limparModalNovo();
            $('#editModal').modal('show');
        });
        
        $('#editModal').on('hidden.bs.modal', function() {
            restaurarTituloModal();
        });
        
        // Importar dados
        $('#btnImportar').click(function() {
            if (confirm('Deseja importar novos dados da tabela de origem?')) {
                $('.loading').show();
                
                $.ajax({
                    url: window.location.href,
                    method: 'POST',
                    data: { action: 'importar' },
                    dataType: 'json',
                    timeout: 30000,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    success: function(response) {
                        $('.loading').hide();
                        
                        if (response.success) {
                            if (response.importados > 0) {
                                showToast('Sucesso!', `Foram importados ${response.importados} registos.`, 'success');
                                setTimeout(() => location.reload(), 2000);
                            } else if (response.total_encontrados === 0) {
                                showToast('Info', 'Nenhum novo registo encontrado para importar.', 'info');
                            } else {
                                showToast('Info', `${response.total_encontrados} registos encontrados, mas nenhum foi importado.`, 'warning');
                            }
                        } else {
                            showToast('Erro!', response.message || 'Erro na importação', 'danger');
                        }
                    },
                    error: function() {
                        $('.loading').hide();
                        showToast('Erro!', 'Erro de conexão ao importar dados.', 'danger');
                    }
                });
            }
        });
        
        // Botão de editar
        $('.btn-edit').click(function() {
            var id = $(this).data('id');
            
            $.ajax({
                url: 'get_documento_rolaria.php',
                method: 'GET',
                data: { id: id },
                dataType: 'json',
                success: function(data) {
                    if (data.success) {
                        $('#edit_id').val(data.dados.ID);
                        $('#edit_Num_Talao').val(data.dados.Num_Talao);
                        $('#edit_Data').val(data.dados.Data);
                        $('#edit_FornecedorID').val(data.dados.FornecedorID || '');
                        $('#edit_Produto').val(data.dados.Produto);
                        setEspecie(data.dados.Especie);
                        $('#edit_certificacao').val(data.dados.Certificacao || '');
                        $('#edit_tipo_certificacao').val(data.dados.Tipo_Certificacao || 1);
                        $('#edit_Perc_Alegacao').val(data.dados.Perc_Alegacao || 0);
                        $('#edit_MCA').val(data.dados.MCA);
                        $('#edit_Num_Manifesto').val(data.dados.Num_Manifesto);
                        $('#edit_Tonelada').val(data.dados.Tonelada);
                        $('#edit_Preco_Tonelada').val(data.dados.Preco_Tonelada);
                        $('#edit_Transp_EUR').val(data.dados.Transp_EUR);
                        $('#edit_Preco_Ton_C_Transporte').val(data.dados.Preco_Ton_C_Transporte);
                        $('#edit_Total').val(data.dados.Total);
                        $('#edit_Total_c_transporte').val(data.dados.Total_c_transporte);
                        $('#edit_CMR').val(data.dados.CMR);
                        $('#edit_Transportador').val(data.dados.Transportador);
                        $('#edit_Observacoes').val(data.dados.Observacoes || '');
                        $('#edit_Guia').val(data.dados.Guia);
                        $('#edit_Data_Guia').val(data.dados.Data_Guia);
                        $('#edit_Fatura').val(String(data.dados.Fatura || ''));
                        $('#edit_Origem').val(data.dados.Origem);
                        
                        $('#edit_tipo_certificacao').trigger('change');
                        toggleAlegacao();
                        calcularValoresFinanceiros();
                        $('#editModal').modal('show');
                    } else {
                        showToast('Erro!', 'Não foi possível carregar os dados.', 'danger');
                    }
                },
                error: function() {
                    showToast('Erro!', 'Erro ao carregar dados.', 'danger');
                }
            });
        });
        
        $('#edit_tipo_certificacao').change(function() {
            toggleAlegacao();
        });
        
        $('#edit_Perc_Alegacao, #edit_Tonelada, #edit_Data').on('input change', function() {
            if ($('#edit_tipo_certificacao').val() > 1) {
                calcularPreviewCreditos();
            }
        });
        
        $('#editForm').submit(function(e) {
            e.preventDefault();
            
            const certificacao = $('#edit_tipo_certificacao').val();
            const alegacao = parseInt($('#edit_Perc_Alegacao').val()) || 0;
            const numTalao = $('#edit_Num_Talao').val();
            
            if (!numTalao || numTalao.trim() === '') {
                showToast('Erro!', 'Nº Talão é obrigatório', 'danger');
                return false;
            }
            
            if (!$('#edit_FornecedorID').val()) {
                showToast('Erro!', 'Selecione um fornecedor', 'danger');
                return false;
            }
            
            if (certificacao > 1 && (alegacao < 0 || alegacao > 100)) {
                showToast('Erro!', 'Alegação deve estar entre 0 e 100%', 'danger');
                return false;
            }
            
            $('.loading').show();
            
            const id = $('#edit_id').val();
            let action = 'update';
            if (!id || id === '') {
                action = 'create';
            }
            
            const formData = $(this).serialize() + '&action=' + action;
            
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
                error: function() {
                    $('.loading').hide();
                    showToast('Erro!', 'Erro ao salvar as alterações.', 'danger');
                }
            });
        });
        
        $('.btn-delete').click(function() {
            var id = $(this).data('id');
            if (confirm('Tem certeza que deseja cancelar este documento? O crédito associado será removido.')) {
                $('.loading').show();
                $.ajax({
                    url: window.location.href,
                    method: 'POST',
                    data: { action: 'delete', id: id },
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
                        showToast('Erro!', 'Erro ao cancelar documento.', 'danger');
                    }
                });
            }
        });
        
        $('.btn-reativar').click(function() {
            var id = $(this).data('id');
            if (confirm('Tem certeza que deseja reativar este documento? O crédito será recriado se aplicável.')) {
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
                        showToast('Erro!', 'Erro ao reativar documento.', 'danger');
                    }
                });
            }
        });
    });
    </script>
</body>
</html>