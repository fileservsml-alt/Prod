<?php
// Função para calcular o número máximo de tábuas e área aproveitada
function calcularOtimizacao($diametro, $largTábua1, $espTábua1, $largTábua2, $espTábua2, $espCorte) {
    $raio = $diametro / 2;
    $areaTronco = pi() * pow($raio, 2);
    
    // Tábua principal (maior largura normalmente)
    $larg1 = $largTábua1 + $espCorte; // cada tábua precisa do espaço de corte
    $esp1 = $espTábua1 + $espCorte;
    
    $larg2 = $largTábua2 + $espCorte;
    $esp2 = $espTábua2 + $espCorte;
    
    // Simulação - vamos empilhar tábuas na largura do tronco
    // Consideramos o diâmetro como largura máxima para disposição horizontal
    
    // Número de tábuas principais que cabem na largura
    $numLarg1 = floor($diametro / $larg1);
    // Quantas camadas de espessura cabem (considerando altura do tronco)
    $numEsp1 = floor($diametro / $esp1);
    $totalTabuas1 = $numLarg1 * $numEsp1;
    
    // Área ocupada pelas tábuas principais
    $areaOcupada1 = $totalTabuas1 * ($largTábua1 * $espTábua1);
    
    // Espaço restante após as principais (para secundárias)
    $restoLargura = $diametro - ($numLarg1 * $larg1);
    $restoEspessura = $diametro - ($numEsp1 * $esp1);
    
    // Tentamos inserir secundárias no espaço restante (simplificado)
    $numLarg2 = floor($restoLargura / $larg2);
    $numEsp2 = floor($restoEspessura / $esp2);
    $totalTabuas2 = $numLarg2 * $numEsp2;
    
    $areaOcupada2 = $totalTabuas2 * ($largTábua2 * $espTábua2);
    
    $areaAproveitada = $areaOcupada1 + $areaOcupada2;
    $areaPerdida = $areaTronco - $areaAproveitada;
    
    $percentualAprov = ($areaAproveitada / $areaTronco) * 100;
    $percentualPerda = ($areaPerdida / $areaTronco) * 100;
    
    return [
        'tabuas_principais' => $totalTabuas1,
        'tabuas_secundarias' => $totalTabuas2,
        'total_tabuas' => $totalTabuas1 + $totalTabuas2,
        'area_aproveitada' => round($areaAproveitada, 2),
        'area_perdida' => round($areaPerdida, 2),
        'percentual_aprov' => round($percentualAprov, 2),
        'percentual_perda' => round($percentualPerda, 2),
        'area_tronco' => round($areaTronco, 2)
    ];
}

$resultado = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $diametro = floatval($_POST['diametro']);
    $larg_tabua1 = floatval($_POST['larg_tabua1']);
    $esp_tabua1 = floatval($_POST['esp_tabua1']);
    $larg_tabua2 = floatval($_POST['larg_tabua2']);
    $esp_tabua2 = floatval($_POST['esp_tabua2']);
    $esp_corte = floatval($_POST['esp_corte']);
    
    $resultado = calcularOtimizacao($diametro, $larg_tabua1, $esp_tabua1, $larg_tabua2, $esp_tabua2, $esp_corte);
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema de Otimização de Madeira</title>
    <style>
        body { font-family: Arial; max-width: 800px; margin: auto; padding: 20px; }
        .form-group { margin-bottom: 15px; }
        label { display: inline-block; width: 200px; }
        input { width: 150px; padding: 5px; }
        button { padding: 10px 20px; background: green; color: white; border: none; cursor: pointer; }
        .resultado { margin-top: 30px; border-top: 2px solid #ccc; padding-top: 20px; }
        .aproveitado { color: green; }
        .perdido { color: red; }
    </style>
</head>
<body>
    <h1>📐 Otimização de Corte de Madeira</h1>
    <form method="post">
        <div class="form-group">
            <label>🌲 Diâmetro do tronco (cm):</label>
            <input type="number" step="0.1" name="diametro" required>
        </div>
        <div class="form-group">
            <label>📏 Tábua principal - Largura (cm):</label>
            <input type="number" step="0.1" name="larg_tabua1" required>
        </div>
        <div class="form-group">
            <label>📏 Tábua principal - Espessura (cm):</label>
            <input type="number" step="0.1" name="esp_tabua1" required>
        </div>
        <div class="form-group">
            <label>🔨 Tábua secundária - Largura (cm):</label>
            <input type="number" step="0.1" name="larg_tabua2" required>
        </div>
        <div class="form-group">
            <label>🔨 Tábua secundária - Espessura (cm):</label>
            <input type="number" step="0.1" name="esp_tabua2" required>
        </div>
        <div class="form-group">
            <label>⚙️ Espessura do corte (cm):</label>
            <input type="number" step="0.1" name="esp_corte" required>
        </div>
        <button type="submit">Calcular Otimização</button>
    </form>

    <?php if ($resultado): ?>
    <div class="resultado">
        <h2>📊 Resultado da Simulação</h2>
        <p><strong>Área total do tronco:</strong> <?= $resultado['area_tronco'] ?> cm²</p>
        <p><strong>✅ Nº de tábuas principais:</strong> <?= $resultado['tabuas_principais'] ?></p>
        <p><strong>🔸 Nº de tábuas secundárias:</strong> <?= $resultado['tabuas_secundarias'] ?></p>
        <p><strong>📦 Total de tábuas produzidas:</strong> <?= $resultado['total_tabuas'] ?></p>
        <hr>
        <p><strong>📐 Área aproveitada:</strong> <?= $resultado['area_aproveitada'] ?> cm²</p>
        <p><strong>🗑️ Área desperdiçada:</strong> <?= $resultado['area_perdida'] ?> cm²</p>
        <p class="aproveitado"><strong>📈 Percentual aproveitado:</strong> <?= $resultado['percentual_aprov'] ?>%</p>
        <p class="perdido"><strong>📉 Percentual desperdiçado:</strong> <?= $resultado['percentual_perda'] ?>%</p>
    </div>
    <?php endif; ?>
</body>
</html>