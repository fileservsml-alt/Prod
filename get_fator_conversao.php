<?php
// get_fator_conversao.php
require_once 'config.php';

header('Content-Type: application/json');

if (isset($_GET['data']) && isset($_GET['toneladas']) && isset($_GET['alegacao'])) {
    $data = $_GET['data'];
    $toneladas = floatval($_GET['toneladas']);
    $alegacao = intval($_GET['alegacao']);
    
    // Buscar fator de conversão
    $sql = "SELECT * FROM tblconversao WHERE DataInicio <= ? ORDER BY DataInicio DESC LIMIT 1";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("s", $data);
    $stmt->execute();
    $result = $stmt->get_result();
    $fator = $result->fetch_assoc();
    
    if ($fator) {
        // Calcular volumes TOTAIS por produto (em m³)
        // NOTA: Se os fatores já estão em m³ por tonelada, não dividir por 1000
        // Se os fatores estão em % ou outro valor, ajuste conforme necessário
        $madeira_total = $toneladas * $fator['Madeira'] / 1000;
        $serrim_total = $toneladas * $fator['Serrim'] / 1000;
        $estilha_total = $toneladas * $fator['Estilha'] / 1000;
        $casca_total = $toneladas * $fator['Casca'] / 1000;
        
        // Calcular volumes por produto baseado na alegação
        $percentualCert = $alegacao / 100;
        $percentualCont = 1 - $percentualCert;
        
        // Para cada produto: Certificado e Controlado
        $madeira_cert = $madeira_total * $percentualCert;
        $madeira_cont = $madeira_total * $percentualCont;
        
        $serrim_cert = $serrim_total * $percentualCert;
        $serrim_cont = $serrim_total * $percentualCont;
        
        $estilha_cert = $estilha_total * $percentualCert;
        $estilha_cont = $estilha_total * $percentualCont;
        
        $casca_cert = $casca_total * $percentualCert;
        $casca_cont = $casca_total * $percentualCont;
        
        // Volume total (soma de todos os produtos)
        $volume_total = $madeira_total + $serrim_total + $estilha_total + $casca_total;
        $volume_cert = $volume_total * $percentualCert;
        $volume_cont = $volume_total * $percentualCont;
        
        echo json_encode([
            'success' => true,
            // Totais gerais
            'volumeTotal' => $volume_total,
            'volumeCert' => $volume_cert,
            'volumeCont' => $volume_cont,
            // Por produto - Totais
            'madeira' => $madeira_total,
            'serrim' => $serrim_total,
            'estilha' => $estilha_total,
            'casca' => $casca_total,
            // Por produto - Certificado
            'madeiraCert' => $madeira_cert,
            'serrimCert' => $serrim_cert,
            'estilhaCert' => $estilha_cert,
            'cascaCert' => $casca_cert,
            // Por produto - Controlado
            'madeiraCont' => $madeira_cont,
            'serrimCont' => $serrim_cont,
            'estilhaCont' => $estilha_cont,
            'cascaCont' => $casca_cont
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Fator de conversão não encontrado para a data ' . $data]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Parâmetros incompletos. Necessário: data, toneladas, alegacao']);
}
?>