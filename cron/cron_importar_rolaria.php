<?php
// cron_importar_rolaria.php

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Acesso negado.');
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../rolaria_functions.php';

$lockFile = sys_get_temp_dir() . '/cron_importar_rolaria.lock';
$fp = fopen($lockFile, 'c');
if ($fp === false) {
    fwrite(STDERR, "Erro: não foi possível abrir/criar o ficheiro de lock em $lockFile\n");
    exit(1);
}
if (!flock($fp, LOCK_EX | LOCK_NB)) {
    echo "Já existe uma importação em curso. A terminar.\n";
    fclose($fp);
    exit(1);
}

// Tenta usar a pasta logs/ do projeto; se não for gravável, cai para /tmp
$logDir = __DIR__ . '/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}
if (!is_dir($logDir) || !is_writable($logDir)) {
    $logDir = sys_get_temp_dir() . '/rolaria_cron_logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
}
$logFile = $logDir . '/cron_importar_' . date('Y-m-d') . '.log';

function logCron($msg) {
    global $logFile;
    $linha = '[' . date('Y-m-d H:i:s') . "] $msg" . PHP_EOL;
    @file_put_contents($logFile, $linha, FILE_APPEND);
    // Também imprime no terminal/output do cron, para nunca perderes a informação
    echo $linha;
}

logCron("=== Início da importação automática (log em: $logDir) ===");
$resultado = importarNovosDados($link, $linknet, 'Cron');

if ($resultado['success']) {
    logCron("Encontrados: {$resultado['total_encontrados']} | Importados: {$resultado['importados']}");
    foreach ($resultado['erros'] as $erro) logCron("ERRO: $erro");
} else {
    logCron("FALHA: " . $resultado['message']);
}
logCron("=== Fim ===");

flock($fp, LOCK_UN);
fclose($fp);