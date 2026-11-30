<?php
// reports/fpdi/autoload.php

// Primeiro, carregar o tFPDF
require_once __DIR__ . '/../tfpdf.php';

// Definir uma classe FPDF que estende tFPDF para compatibilidade
if (!class_exists('FPDF')) {
    class FPDF extends tFPDF {}
}

// Autoloader do FPDI
spl_autoload_register(function ($class) {
    $prefix = 'setasign\\Fpdi\\';
    $base_dir = __DIR__ . '/src/';
    
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    
    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
    
    if (file_exists($file)) {
        require $file;
        return true;
    }
    
    return false;
});

// Carregar classes principais
$files = [
    __DIR__ . '/src/Fpdi.php',
    __DIR__ . '/src/FpdfTpl.php',
    __DIR__ . '/src/FpdiTrait.php',
];

foreach ($files as $file) {
    if (file_exists($file)) {
        require_once $file;
    }
}
?>