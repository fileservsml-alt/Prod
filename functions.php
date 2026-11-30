<?php
function getCertificacaoNome($certificacaoId) {
    global $link;
    static $certificacaoCache = [];
    
    if (empty($certificacaoId) || $certificacaoId == 1) {
        return 'Não certificada';
    }
    
    if (isset($certificacaoCache[$certificacaoId])) {
        return $certificacaoCache[$certificacaoId];
    }
    
    $stmt = $link->prepare("SELECT Tipo FROM tblcertificacao WHERE CertID = ?");
    if ($stmt) {
        $stmt->bind_param("i", $certificacaoId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        $nome = $row['Tipo'] ?? 'Certificação ' . $certificacaoId;
        $certificacaoCache[$certificacaoId] = $nome;
        return $nome;
    }
    
    return 'Certificação ' . $certificacaoId;
}

function renderCertificacaoBadge($certificacao, $showText = true) {
    // Se for 1 ou vazio, não certificada - não mostra nada
    if (empty($certificacao) || $certificacao == 1) {
        return '';
    }
    
    // Cores por tipo de certificação (ajuste conforme necessário)
    $badgeColors = [
        2 => 'bg-success',    // ISO
        3 => 'bg-primary',    // CE
        4 => 'bg-warning',    // EN
        5 => 'bg-danger',     // NBR
        6 => 'bg-info',       // UL
        7 => 'bg-secondary',  // CSA
        8 => 'bg-purple',     // Outras
    ];
    
    $badgeClass = $badgeColors[$certificacao] ?? 'bg-info';
    $certificacaoNome = getCertificacaoNome($certificacao);
    
    // Versão compacta (apenas ícone) ou com texto
    if ($showText) {
        $html = '<span class="badge ' . $badgeClass . ' ms-1 certificacao-badge" title="' . htmlspecialchars($certificacaoNome) . '">';
        $html .= '<i class="bi bi-patch-check-fill me-1"></i>';
        $html .= htmlspecialchars($certificacaoNome);
        $html .= '</span>';
    } else {
        $html = '<span class="badge ' . $badgeClass . ' ms-1 certificacao-badge-icon" title="' . htmlspecialchars($certificacaoNome) . '">';
        $html .= '<i class="bi bi-patch-check-fill"></i>';
        $html .= '</span>';
    }
    
    return $html;
}

/**
 * Verifica se uma carga/nprod é certificada
 */
function isCertificada($certificacao) {
    return !empty($certificacao) && $certificacao != 1;
}

/**
 * Obtém todas as certificações (para usar em selects, etc)
 */
function getAllCertificacoes() {
    global $link;
    $stmt = $link->prepare("SELECT CertID, Tipo FROM tblcertificacao ORDER BY CertID");
    $stmt->execute();
    $result = $stmt->get_result();
    $certificacoes = [];
    while ($row = $result->fetch_assoc()) {
        $certificacoes[] = $row;
    }
    $stmt->close();
    return $certificacoes;
}

/**
 * Renderiza um ícone simples de certificação (versão ultra-compacta)
 */
function renderCertificacaoIcone($certificacao) {
    if (empty($certificacao) || $certificacao == 1) {
        return '';
    }
    
    $colors = [
        2 => '#198754',  // verde
        3 => '#0d6efd',  // azul
        4 => '#ffc107',  // amarelo
        5 => '#dc3545',  // vermelho
        6 => '#0dcaf0',  // ciano
        7 => '#6c757d',  // cinza
    ];
    
    $color = $colors[$certificacao] ?? '#0dcaf0';
    $certificacaoNome = getCertificacaoNome($certificacao);
    
    return '<i class="bi bi-patch-check-fill certificacao-icone" style="color: ' . $color . '; font-size: 14px;" title="' . htmlspecialchars($certificacaoNome) . '"></i>';
}

/**
 * Função para uso nos planos - retorna HTML do badge com configurações padrão
 */
function getCertificacaoHtml($certificacao, $tipo = 'badge') {
    switch ($tipo) {
        case 'icon':
            return renderCertificacaoIcone($certificacao);
        case 'badge-icon':
            return renderCertificacaoBadge($certificacao, false);
        case 'badge':
        default:
            return renderCertificacaoBadge($certificacao, true);
    }
}

function updateNprodState($link, $nprodid, $estado_nprod){
    $username = $_SESSION['username'] ?? null;
    $currentTime = date('Y-m-d H:i:s');
    if ($estado_nprod == 0){
        $stmt = $link->prepare("UPDATE tblnprod SET Nprod = NULL, NumNprod = NULL, Estado = ?, canceled_by = ?, canceled_at = ? WHERE NprodID = ?");
    } else {
        $stmt = $link->prepare("UPDATE tblnprod SET Estado = ?, Edited_by = ?, Edited_at = ? WHERE NprodID = ?");
    }
    $stmt->bind_param("issi", $estado_nprod, $username, $currentTime, $nprodid);
    $stmt->execute();
    $stmt->close();
}

function updateCargadState($link, $nprodid, $estado_carga){
    $username = $_SESSION['username'] ?? null;
    $currentTime = date('Y-m-d H:i:s');
    
    if ($estado_carga == 0) {
        $stmt = $link->prepare("UPDATE tblcargas SET Estado = ?, canceled_by = ?, canceled_at = ?, Carga = NULL WHERE Nprod = ?");
    } else {
        $stmt = $link->prepare("UPDATE tblcargas SET Estado = ?, Edited_by = ?, Edited_at = ? WHERE Nprod = ?");
    }
    
    $stmt->bind_param("issi", $estado_carga, $username, $currentTime, $nprodid);
    $stmt->execute();
    $stmt->close();
}
?>