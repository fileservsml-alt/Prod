<?php
require_once __DIR__ . '/config.php';
require_once 'config.php';
checkAuth();

$distritos = [
    'Aveiro','Beja','Braga','Bragança','Castelo Branco','Coimbra','Évora','Faro',
    'Guarda','Leiria','Lisboa','Portalegre','Porto','Santarém','Setúbal',
    'Viana do Castelo','Vila Real','Viseu','Açores','Madeira'
];
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
<meta charset="UTF-8">
<title>Gestão de Fornecedores</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
    .card-header-tabs .nav-link.active { font-weight:600; }
    #tblFornecedores tbody tr { cursor:pointer; }
    #tblFornecedores tbody tr:hover { background:#eef4ff; }
    .badge-ativo { font-size:.75rem; }
    .subtable-actions { white-space:nowrap; width:1%; }
    .required:after { content:" *"; color:#dc3545; }
    .fornecedor-locked-msg { display:none; }
    .tab-disabled { pointer-events:none; opacity:.5; }
</style>
</head>
<body>
    <?php include "menu.php"; ?>
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0"><i class="bi bi-truck"></i> Gestão de Fornecedores</h4>
        <?php if (podeVerPrecos()): ?>
        <button class="btn btn-primary" id="btnNovoFornecedor">
            <i class="bi bi-plus-lg"></i> Novo Fornecedor
        </button>
        <?php endif; ?>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-2">
                <div class="col-md-4">
                    <input type="text" id="filtroTexto" class="form-control" placeholder="Pesquisar por código, nome, NIF, localidade...">
                </div>
                <div class="col-md-3">
                    <select id="filtroAtivo" class="form-select">
                        <option value="1" selected>Apenas ativos</option>
                        <option value="0">Apenas inativos</option>
                        <option value="">Todos</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <select id="filtroDistrito" class="form-select">
                        <option value="">Todos os distritos</option>
                        <?php foreach ($distritos as $d): ?>
                            <option value="<?= htmlspecialchars($d) ?>"><?= htmlspecialchars($d) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-outline-secondary w-100" id="btnFiltrar">
                        <i class="bi bi-search"></i> Filtrar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0 align-middle" id="tblFornecedores">
                    <thead class="table-light">
                        <tr>
                            <th>Código</th>
                            <th>Nome</th>
                            <th>NIF</th>
                            <th>Localidade</th>
                            <th>Distrito</th>
                            <th>Telefone</th>
                            <th>Certificações</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody><!-- preenchido via AJAX --></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- MODAL FICHA FORNECEDOR -->
<div class="modal fade" id="modalFornecedor" tabindex="-1" data-bs-backdrop="static">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">
            <span id="modalFornecedorTitulo">Novo Fornecedor</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">

        <ul class="nav nav-tabs card-header-tabs mb-3" id="fornecedorTabs">
            <li class="nav-item">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabGeral" type="button">Dados Gerais</button>
            </li>
            <li class="nav-item">
                <button class="nav-link tab-requer-id" data-bs-toggle="tab" data-bs-target="#tabContactos" type="button">Contactos</button>
            </li>
            <li class="nav-item">
                <button class="nav-link tab-requer-id" data-bs-toggle="tab" data-bs-target="#tabCertificados" type="button">Certificados</button>
            </li>
            <?php if (podeVerPrecos()): ?>
            <li class="nav-item">
                <button class="nav-link tab-requer-id" data-bs-toggle="tab" data-bs-target="#tabPrecos" type="button">Preços</button>
            </li>
            <?php endif; ?>
            <li class="nav-item">
                <button class="nav-link tab-requer-id" data-bs-toggle="tab" data-bs-target="#tabDocumentos" type="button">Documentos</button>
            </li>
        </ul>

        <div class="alert alert-info fornecedor-locked-msg" id="msgGuardarPrimeiro">
            Grava os dados gerais primeiro para poderes adicionar contactos, certificados, preços e documentos.
        </div>

        <div class="tab-content">

            <!-- TAB DADOS GERAIS -->
            <div class="tab-pane fade show active" id="tabGeral">
                <input type="hidden" id="fFornecedorID" value="">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label required">Código</label>
                        <input type="text" class="form-control" id="fCodigo" maxlength="20">
                    </div>
                    <div class="col-md-9">
                        <label class="form-label required">Nome</label>
                        <input type="text" class="form-control" id="fNome" maxlength="150">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">NIF</label>
                        <input type="text" class="form-control" id="fNIF" maxlength="20">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Morada</label>
                        <input type="text" class="form-control" id="fMorada" maxlength="255">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Código Postal</label>
                        <input type="text" class="form-control" id="fCodigoPostal" maxlength="10" placeholder="0000-000">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Localidade</label>
                        <input type="text" class="form-control" id="fLocalidade" maxlength="100">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Distrito</label>
                        <select class="form-select" id="fDistrito">
                            <option value="">-- Selecionar --</option>
                            <?php foreach ($distritos as $d): ?>
                                <option value="<?= htmlspecialchars($d) ?>"><?= htmlspecialchars($d) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">País</label>
                        <input type="text" class="form-control" id="fPais" maxlength="50" value="Portugal">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Telefone</label>
                        <input type="text" class="form-control" id="fTelefone" maxlength="30">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Telemóvel</label>
                        <input type="text" class="form-control" id="fTelemovel" maxlength="30">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control" id="fEmail" maxlength="150">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Website</label>
                        <input type="text" class="form-control" id="fWebsite" maxlength="150">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">IBAN</label>
                        <input type="text" class="form-control" id="fIBAN" maxlength="50">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Estado</label>
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" id="fAtivo" checked>
                            <label class="form-check-label" for="fAtivo">Ativo</label>
                        </div>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Observações</label>
                        <textarea class="form-control" id="fObservacoes" rows="2"></textarea>
                    </div>

                    <div class="col-12">
                        <hr>
                        <h6 class="text-muted">Códigos de Fornecedor</h6>
                        <div id="areaCodigosExternos" class="tab-disabled">
                            <table class="table table-sm" id="tblCodigosExternos">
                                <thead>
                                    <tr><th>Código</th><th>Observações</th><th class="subtable-actions"></th></tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnAddCodigoExterno">
                                <i class="bi bi-plus"></i> Adicionar código
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB CONTACTOS -->
            <div class="tab-pane fade" id="tabContactos">
                <div class="d-flex justify-content-end mb-2">
                    <button type="button" class="btn btn-sm btn-primary" id="btnNovoContacto">
                        <i class="bi bi-plus-lg"></i> Novo Contacto
                    </button>
                </div>
                <table class="table table-sm table-hover">
                    <thead>
                        <tr><th>Nome</th><th>Função</th><th>Telefone</th><th>Telemóvel</th><th>Email</th><th>Principal</th><th class="subtable-actions"></th></tr>
                    </thead>
                    <tbody id="tbodyContactos"></tbody>
                </table>
            </div>

            <!-- TAB CERTIFICADOS -->
            <div class="tab-pane fade" id="tabCertificados">
                <div class="d-flex justify-content-end mb-2">
                    <button type="button" class="btn btn-sm btn-primary" id="btnNovoCertificado">
                        <i class="bi bi-plus-lg"></i> Novo Certificado
                    </button>
                </div>
                <table class="table table-sm table-hover">
                    <thead>
                        <tr><th>Tipo</th><th>Nº Certificado</th><th>Entidade</th><th>Validade</th><th>Estado</th><th>Ficheiro</th><th class="subtable-actions"></th></tr>
                    </thead>
                    <tbody id="tbodyCertificados"></tbody>
                </table>
            </div>

            <!-- TAB PREÇOS -->
            <?php if (podeVerPrecos()): ?>
            <div class="tab-pane fade" id="tabPrecos">
                <div class="d-flex justify-content-end mb-2">
                    <button type="button" class="btn btn-sm btn-primary" id="btnNovoPreco">
                        <i class="bi bi-plus-lg"></i> Novo Preço
                    </button>
                </div>
                <table class="table table-sm table-hover">
                    <thead>
                        <tr>
                            <th>Espécie</th><th>Qualidade</th><th>Diâmetro</th><th>Comprimento</th>
                            <th>Certif.</th><th>Preço</th><th>Unid.</th><th>Início</th><th>Fim</th><th>Ativo</th><th class="subtable-actions"></th>
                        </tr>
                    </thead>
                    <tbody id="tbodyPrecos"></tbody>
                </table>
            </div>
            <?php endif; ?>

            <!-- TAB DOCUMENTOS -->
            <div class="tab-pane fade" id="tabDocumentos">
                <div class="d-flex justify-content-end mb-2">
                    <button type="button" class="btn btn-sm btn-primary" id="btnNovoDocumento">
                        <i class="bi bi-plus-lg"></i> Novo Documento
                    </button>
                </div>
                <table class="table table-sm table-hover">
                    <thead>
                        <tr><th>Tipo</th><th>Nome</th><th>Data</th><th>Ficheiro</th><th class="subtable-actions"></th></tr>
                    </thead>
                    <tbody id="tbodyDocumentos"></tbody>
                </table>
            </div>

        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
        <button type="button" class="btn btn-primary" id="btnGuardarFornecedor">
            <i class="bi bi-save"></i> Guardar
        </button>
      </div>
    </div>
  </div>
</div>

<!-- MODAL GENÉRICO PARA SUB-REGISTOS (Contacto / Certificado / Preço / Documento / Código Externo) -->
<div class="modal fade" id="modalSubRegisto" tabindex="-1" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modalSubRegistoTitulo">Registo</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="modalSubRegistoBody">
        <!-- conteúdo dinâmico gerado por JS conforme o tipo -->
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="button" class="btn btn-primary" id="btnGuardarSubRegisto">Guardar</button>
      </div>
    </div>
  </div>
</div>

<script src="fornecedores.js"></script>
</body>
</html>