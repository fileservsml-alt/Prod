    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
	
    <!-- Dependências CSS -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/jqueryui/1.12.1/jquery-ui.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Dependências JS -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
	<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jqueryui/1.12.1/jquery-ui.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>

<?php
// ---------------------------------------------------------------------------
// Tema visual (cores) e modo escuro — ver css/app.css
// Para mudar o tema de uma página, edite o array abaixo (nome do ficheiro sem .php).
// As páginas de tablet têm um desenho próprio e não usam o app.css.
// ---------------------------------------------------------------------------
$__pagina = basename($_SERVER['SCRIPT_NAME'] ?? '', '.php');
if (strpos($__pagina, 'tablet') !== 0) {
    $__temas = [
        'cargas' => [
            'mainmenu', 'calendarionprod', 'cargas', 'createcarga', 'criarnprod', 'editarcarga',
            'editarnprod', 'editnprod', 'update_estado_cargas', 'resumoprod',
        ],
        'malotes' => [
            'criarlote', 'criarmalote', 'editar', 'editarlote', 'editarmalote', 'editmalote',
            'layoutmalotes', 'madeirasemcliente', 'malotesimportados', 'passaportes',
        ],
        'rolaria' => [
            'balanco_cert', 'conversao', 'creditos', 'dashboard', 'especies', 'gestao_vendas',
            'import_report', 'inventario_mensal', 'optimizacao', 'relatorio_mensal_creditos',
            'rolaria', 'rolaria_stats', 'saidas',
        ],
        'entidades' => [
            'criarcliente', 'editarcliente', 'fornecedores', 'gerir_contactos', 'gestao_clientes',
            'gestao_fornecedores', 'gestao_transportadores', 'subclientes',
        ],
    ];
    $__tema = 'cargas';
    foreach ($__temas as $__nome => $__paginas) {
        if (in_array($__pagina, $__paginas, true)) { $__tema = $__nome; break; }
    }
    $__appcss = __DIR__ . '/css/app.css';
    ?>
    <script>
    (function () {
        var d = document.documentElement;
        d.setAttribute('data-tema', '<?= $__tema ?>');
        try { if (localStorage.getItem('theme') === 'dark') d.setAttribute('data-bs-theme', 'dark'); } catch (e) {}
    })();
    </script>
    <link rel="stylesheet" href="css/app.css?v=<?= is_file($__appcss) ? filemtime($__appcss) : 1 ?>">
    <?php
}
?>
