const AJAX_URL = 'fornecedores_ajax.php';

let modalFornecedor, modalSubRegisto;
let fornecedorAtualID = null;
let subRegistoAtual = { tipo: null, id: null }; // tipo: 'contacto' | 'certificado' | 'preco' | 'documento' | 'codigo_externo'

$(function () {
    modalFornecedor = new bootstrap.Modal('#modalFornecedor');
    modalSubRegisto = new bootstrap.Modal('#modalSubRegisto');

    carregarListaFornecedores();

    $('#btnFiltrar').on('click', carregarListaFornecedores);
    $('#filtroTexto').on('keypress', function (e) {
        if (e.which === 13) carregarListaFornecedores();
    });

    $('#btnNovoFornecedor').on('click', abrirNovoFornecedor);
    $('#btnGuardarFornecedor').on('click', guardarFornecedor);

    $('#btnAddCodigoExterno').on('click', () => abrirSubRegisto('codigo_externo'));
    $('#btnNovoContacto').on('click', () => abrirSubRegisto('contacto'));
    $('#btnNovoCertificado').on('click', () => abrirSubRegisto('certificado'));
    $('#btnNovoPreco').on('click', () => abrirSubRegisto('preco'));
    $('#btnNovoDocumento').on('click', () => abrirSubRegisto('documento'));

    $('#btnGuardarSubRegisto').on('click', guardarSubRegisto);
});

/* ==================== LISTAGEM ==================== */

function carregarListaFornecedores() {
    const params = {
        texto: $('#filtroTexto').val().trim(),
        ativo: $('#filtroAtivo').val(),
        distrito: $('#filtroDistrito').val()
    };
    $.get(AJAX_URL, Object.assign({ action: 'list_fornecedores' }, params), function (resp) {
        if (!resp.success) { alert(resp.error || 'Erro ao carregar fornecedores.'); return; }
        const $tbody = $('#tblFornecedores tbody').empty();
        if (resp.data.length === 0) {
            $tbody.append('<tr><td colspan="8" class="text-center text-muted py-3">Sem resultados.</td></tr>');
            return;
        }
        resp.data.forEach(f => {
            const badge = f.Ativo == 1
                ? '<span class="badge bg-success badge-ativo">Ativo</span>'
                : '<span class="badge bg-secondary badge-ativo">Inativo</span>';
            const certBadges = badgesCertificacoes(f.CertificacoesValidas);
            const tr = $(`
                <tr data-id="${f.FornecedorID}">
                    <td>${escapeHtml(f.Codigo)}</td>
                    <td>${escapeHtml(f.Nome)}</td>
                    <td>${escapeHtml(f.NIF || '')}</td>
                    <td>${escapeHtml(f.Localidade || '')}</td>
                    <td>${escapeHtml(f.Distrito || '')}</td>
                    <td>${escapeHtml(f.Telefone || '')}</td>
                    <td>${certBadges}</td>
                    <td>${badge}</td>
                </tr>
            `);
            tr.on('click', () => abrirEditarFornecedor(f.FornecedorID));
            $tbody.append(tr);
        });
    }, 'json');
}

/**
 * Devolve o HTML com os badges das certificações válidas de um fornecedor,
 * a partir da string "FSC,PEFC,..." devolvida pelo backend (list_fornecedores).
 */
function badgesCertificacoes(certificacoesStr) {
    if (!certificacoesStr) return '<span class="text-muted">—</span>';
    const cores = { 'FSC': 'success', 'FSC-CW': 'success', 'PEFC': 'primary', 'PEFC-FM': 'primary' };
    return certificacoesStr.split(',').map(tipo => {
        const cor = cores[tipo] || 'secondary';
        return `<span class="badge bg-${cor} me-1">${escapeHtml(tipo)}</span>`;
    }).join('');
}

/**
 * Devolve o URL de pesquisa do certificado na entidade certificadora, ou null
 * quando a entidade não disponibiliza uma pesquisa direta por número.
 */
function linkPesquisaCertificado(tipo, numero) {
    numero = (numero || '').trim();
    if (!numero) return null;
    switch (tipo) {
        case 'FSC':
        case 'FSC-CW':
            return `https://search.fsc.org/pt/search/?search=${encodeURIComponent(numero)}&page=1&clear=true`;
        case 'PEFC':
        case 'PEFC-FM':
            // O PEFC não tem pesquisa direta por número, apenas um formulário de pesquisa.
            return 'https://one.pefc.org/';
        default:
            return null;
    }
}

/* ==================== MODAL FORNECEDOR ==================== */

function abrirNovoFornecedor() {
    fornecedorAtualID = null;
    limparFormularioFornecedor();
    $('#modalFornecedorTitulo').text('Novo Fornecedor');
    bloquearTabsDependentes(true);
    modalFornecedor.show();
}

function abrirEditarFornecedor(id) {
    $.get(AJAX_URL, { action: 'get_fornecedor', id }, function (resp) {
        if (!resp.success) { alert(resp.error || 'Erro ao carregar fornecedor.'); return; }
        fornecedorAtualID = id;
        preencherFormularioFornecedor(resp.data, resp.codigos_externos);
        $('#modalFornecedorTitulo').text('Editar Fornecedor — ' + resp.data.Nome);
        bloquearTabsDependentes(false);
        carregarContactos();
        carregarCertificados();
        carregarPrecos();
        carregarDocumentos();
        modalFornecedor.show();
    }, 'json');
}

function limparFormularioFornecedor() {
    $('#fFornecedorID').val('');
    ['fCodigo','fNome','fNIF','fMorada','fCodigoPostal','fLocalidade','fTelefone','fTelemovel','fEmail','fWebsite','fIBAN','fObservacoes']
        .forEach(id => $('#' + id).val(''));
    $('#fPais').val('Portugal');
    $('#fDistrito').val('');
    $('#fAtivo').prop('checked', true);
    $('#tblCodigosExternos tbody').empty();
    $('#tbodyContactos').empty();
    $('#tbodyCertificados').empty();
    $('#tbodyPrecos').empty();
    $('#tbodyDocumentos').empty();
    // volta sempre ao separador de Dados Gerais
    bootstrap.Tab.getOrCreateInstance(document.querySelector('#fornecedorTabs .nav-link')).show();
}

function preencherFormularioFornecedor(f, codigosExternos) {
    $('#fFornecedorID').val(f.FornecedorID);
    $('#fCodigo').val(f.Codigo);
    $('#fNome').val(f.Nome);
    $('#fNIF').val(f.NIF);
    $('#fMorada').val(f.Morada);
    $('#fCodigoPostal').val(f.CodigoPostal);
    $('#fLocalidade').val(f.Localidade);
    $('#fDistrito').val(f.Distrito);
    $('#fPais').val(f.Pais || 'Portugal');
    $('#fTelefone').val(f.Telefone);
    $('#fTelemovel').val(f.Telemovel);
    $('#fEmail').val(f.Email);
    $('#fWebsite').val(f.Website);
    $('#fIBAN').val(f.IBAN);
    $('#fAtivo').prop('checked', f.Ativo == 1);
    $('#fObservacoes').val(f.Observacoes);

    const $tbody = $('#tblCodigosExternos tbody').empty();
    (codigosExternos || []).forEach(c => {
        const tr = $(`
            <tr data-id="${c.CodigoID}">
                <td>${escapeHtml(c.CodigoExterno)}</td>
                <td>${escapeHtml(c.Observacoes || '')}</td>
                <td class="subtable-actions">
                    <button class="btn btn-sm btn-outline-primary btn-editar"><i class="bi bi-pencil"></i></button>
                    <button class="btn btn-sm btn-outline-danger btn-eliminar"><i class="bi bi-trash"></i></button>
                </td>
            </tr>
        `);
        tr.find('.btn-editar').on('click', () => abrirSubRegisto('codigo_externo', c.CodigoID, c));
        tr.find('.btn-eliminar').on('click', () => eliminarSubRegisto('codigo_externo', c.CodigoID));
        $tbody.append(tr);
    });
}

function bloquearTabsDependentes(bloquear) {
    $('.tab-requer-id').toggleClass('tab-disabled', bloquear);
    $('#areaCodigosExternos').toggleClass('tab-disabled', bloquear);
    $('#msgGuardarPrimeiro').toggle(bloquear);
}

function guardarFornecedor() {
    const codigo = $('#fCodigo').val().trim();
    const nome = $('#fNome').val().trim();
    if (!codigo || !nome) {
        alert('Código e Nome são obrigatórios.');
        return;
    }
    const dados = {
        action: 'save_fornecedor',
        FornecedorID: $('#fFornecedorID').val(),
        Codigo: codigo,
        Nome: nome,
        NIF: $('#fNIF').val().trim(),
        Morada: $('#fMorada').val().trim(),
        CodigoPostal: $('#fCodigoPostal').val().trim(),
        Localidade: $('#fLocalidade').val().trim(),
        Distrito: $('#fDistrito').val(),
        Pais: $('#fPais').val().trim(),
        Telefone: $('#fTelefone').val().trim(),
        Telemovel: $('#fTelemovel').val().trim(),
        Email: $('#fEmail').val().trim(),
        Website: $('#fWebsite').val().trim(),
        IBAN: $('#fIBAN').val().trim(),
        Ativo: $('#fAtivo').is(':checked') ? 1 : 0,
        Observacoes: $('#fObservacoes').val().trim()
    };
    $.post(AJAX_URL, dados, function (resp) {
        if (!resp.success) { alert(resp.error || 'Erro ao guardar fornecedor.'); return; }
        fornecedorAtualID = resp.FornecedorID;
        $('#fFornecedorID').val(fornecedorAtualID);
        bloquearTabsDependentes(false);
        carregarListaFornecedores();
        // mantém o modal aberto para permitir continuar a preencher contactos/certificados/etc.
        $('#modalFornecedorTitulo').text('Editar Fornecedor — ' + dados.Nome);
    }, 'json');
}

/* ==================== CONTACTOS ==================== */

function carregarContactos() {
    $.get(AJAX_URL, { action: 'list_contactos', fornecedor_id: fornecedorAtualID }, function (resp) {
        const $tbody = $('#tbodyContactos').empty();
        if (!resp.success) return;
        if (resp.data.length === 0) {
            $tbody.append('<tr><td colspan="7" class="text-center text-muted">Sem contactos.</td></tr>');
            return;
        }
        resp.data.forEach(c => {
            const principal = c.Principal == 1 ? '<i class="bi bi-star-fill text-warning"></i>' : '';
            const tr = $(`
                <tr>
                    <td>${escapeHtml(c.Nome)}</td>
                    <td>${escapeHtml(c.Funcao || '')}</td>
                    <td>${escapeHtml(c.Telefone || '')}</td>
                    <td>${escapeHtml(c.Telemovel || '')}</td>
                    <td>${escapeHtml(c.Email || '')}</td>
                    <td class="text-center">${principal}</td>
                    <td class="subtable-actions">
                        <button class="btn btn-sm btn-outline-primary btn-editar"><i class="bi bi-pencil"></i></button>
                        <button class="btn btn-sm btn-outline-danger btn-eliminar"><i class="bi bi-trash"></i></button>
                    </td>
                </tr>
            `);
            tr.find('.btn-editar').on('click', () => abrirSubRegisto('contacto', c.ContactoID, c));
            tr.find('.btn-eliminar').on('click', () => eliminarSubRegisto('contacto', c.ContactoID, 'tbodyContactos'));
            $tbody.append(tr);
        });
    }, 'json');
}

/* ==================== CERTIFICADOS ==================== */

function carregarCertificados() {
    $.get(AJAX_URL, { action: 'list_certificados', fornecedor_id: fornecedorAtualID }, function (resp) {
        const $tbody = $('#tbodyCertificados').empty();
        if (!resp.success) return;
        if (resp.data.length === 0) {
            $tbody.append('<tr><td colspan="7" class="text-center text-muted">Sem certificados.</td></tr>');
            return;
        }
        resp.data.forEach(c => {
            const estadoBadge = badgeEstadoCertificado(c.Estado);
            const ficheiroLink = c.Ficheiro
                ? `<a href="uploads/fornecedores/${encodeURIComponent(c.Ficheiro)}" target="_blank"><i class="bi bi-file-earmark-text"></i> Ver</a>`
                : '<span class="text-muted">—</span>';
            const urlPesquisa = linkPesquisaCertificado(c.Tipo, c.NumeroCertificado);
            const numeroComLink = urlPesquisa
                ? `${escapeHtml(c.NumeroCertificado)} <a href="${urlPesquisa}" target="_blank" rel="noopener" title="Pesquisar certificado na entidade certificadora"><i class="bi bi-box-arrow-up-right"></i></a>`
                : escapeHtml(c.NumeroCertificado);
            const tr = $(`
                <tr>
                    <td>${escapeHtml(c.Tipo)}</td>
                    <td>${numeroComLink}</td>
                    <td>${escapeHtml(c.EntidadeEmissora || '')}</td>
                    <td>${formatarData(c.DataValidade)}</td>
                    <td>${estadoBadge}</td>
                    <td>${ficheiroLink}</td>
                    <td class="subtable-actions">
                        <button class="btn btn-sm btn-outline-primary btn-editar"><i class="bi bi-pencil"></i></button>
                        <button class="btn btn-sm btn-outline-danger btn-eliminar"><i class="bi bi-trash"></i></button>
                    </td>
                </tr>
            `);
            tr.find('.btn-editar').on('click', () => abrirSubRegisto('certificado', c.CertificadoID, c));
            tr.find('.btn-eliminar').on('click', () => eliminarSubRegisto('certificado', c.CertificadoID, 'tbodyCertificados'));
            $tbody.append(tr);
        });
    }, 'json');
}

function badgeEstadoCertificado(estado) {
    const cores = { 'Válido': 'success', 'Expirado': 'secondary', 'Suspenso': 'warning', 'Cancelado': 'danger' };
    const cor = cores[estado] || 'secondary';
    return `<span class="badge bg-${cor}">${escapeHtml(estado)}</span>`;
}

/* ==================== PREÇOS ==================== */

function carregarPrecos() {
    $.get(AJAX_URL, { action: 'list_precos', fornecedor_id: fornecedorAtualID }, function (resp) {
        const $tbody = $('#tbodyPrecos').empty();
        if (!resp.success) return;
        if (resp.data.length === 0) {
            $tbody.append('<tr><td colspan="11" class="text-center text-muted">Sem preços.</td></tr>');
            return;
        }
        resp.data.forEach(p => {
            const diam = (p.DiametroMin || p.DiametroMax) ? `${p.DiametroMin ?? ''} - ${p.DiametroMax ?? ''}` : '';
            const comp = (p.ComprimentoMin || p.ComprimentoMax) ? `${p.ComprimentoMin ?? ''} - ${p.ComprimentoMax ?? ''}` : '';
            const ativoBadge = p.Ativo == 1
                ? '<span class="badge bg-success">Sim</span>'
                : '<span class="badge bg-secondary">Não</span>';
            const tr = $(`
                <tr>
                    <td>${escapeHtml(p.Especie || '')}</td>
                    <td>${escapeHtml(p.Qualidade || '')}</td>
                    <td>${diam}</td>
                    <td>${comp}</td>
                    <td>${escapeHtml(p.Certificacao)}</td>
                    <td>${Number(p.Preco).toFixed(2)} €</td>
                    <td>${escapeHtml(p.Unidade)}</td>
                    <td>${formatarData(p.DataInicio)}</td>
                    <td>${formatarData(p.DataFim)}</td>
                    <td>${ativoBadge}</td>
                    <td class="subtable-actions">
                        <button class="btn btn-sm btn-outline-primary btn-editar"><i class="bi bi-pencil"></i></button>
                        <button class="btn btn-sm btn-outline-danger btn-eliminar"><i class="bi bi-trash"></i></button>
                    </td>
                </tr>
            `);
            tr.find('.btn-editar').on('click', () => abrirSubRegisto('preco', p.PrecoID, p));
            tr.find('.btn-eliminar').on('click', () => eliminarSubRegisto('preco', p.PrecoID, 'tbodyPrecos'));
            $tbody.append(tr);
        });
    }, 'json');
}

/* ==================== DOCUMENTOS ==================== */

function carregarDocumentos() {
    $.get(AJAX_URL, { action: 'list_documentos', fornecedor_id: fornecedorAtualID }, function (resp) {
        const $tbody = $('#tbodyDocumentos').empty();
        if (!resp.success) return;
        if (resp.data.length === 0) {
            $tbody.append('<tr><td colspan="5" class="text-center text-muted">Sem documentos.</td></tr>');
            return;
        }
        resp.data.forEach(d => {
            const ficheiroLink = d.Ficheiro
                ? `<a href="uploads/fornecedores/${encodeURIComponent(d.Ficheiro)}" target="_blank"><i class="bi bi-file-earmark-text"></i> Ver</a>`
                : '<span class="text-muted">—</span>';
            const tr = $(`
                <tr>
                    <td>${escapeHtml(d.Tipo || '')}</td>
                    <td>${escapeHtml(d.NomeDocumento || '')}</td>
                    <td>${formatarData(d.DataDocumento)}</td>
                    <td>${ficheiroLink}</td>
                    <td class="subtable-actions">
                        <button class="btn btn-sm btn-outline-primary btn-editar"><i class="bi bi-pencil"></i></button>
                        <button class="btn btn-sm btn-outline-danger btn-eliminar"><i class="bi bi-trash"></i></button>
                    </td>
                </tr>
            `);
            tr.find('.btn-editar').on('click', () => abrirSubRegisto('documento', d.DocumentoID, d));
            tr.find('.btn-eliminar').on('click', () => eliminarSubRegisto('documento', d.DocumentoID, 'tbodyDocumentos'));
            $tbody.append(tr);
        });
    }, 'json');
}

/* ==================== MODAL GENÉRICO DE SUB-REGISTOS ==================== */

const TITULOS_SUBREGISTO = {
    contacto: 'Contacto',
    certificado: 'Certificado',
    preco: 'Preço',
    documento: 'Documento',
    codigo_externo: 'Código Externo'
};

function abrirSubRegisto(tipo, id = null, dados = null) {
    subRegistoAtual = { tipo, id };
    $('#modalSubRegistoTitulo').text((id ? 'Editar ' : 'Novo ') + TITULOS_SUBREGISTO[tipo]);
    $('#modalSubRegistoBody').html(gerarFormularioSubRegisto(tipo, dados));
    if (tipo === 'certificado') {
        atualizarLinkPesquisaCertificado();
        $('#sTipo, #sNumeroCertificado').on('input change', atualizarLinkPesquisaCertificado);
    }
    modalSubRegisto.show();
}

/**
 * Atualiza, no formulário do certificado, o link de pesquisa na entidade
 * certificadora consoante o Tipo e Nº Certificado atualmente preenchidos.
 */
function atualizarLinkPesquisaCertificado() {
    const tipo = $('#sTipo').val();
    const numero = $('#sNumeroCertificado').val();
    const $link = $('#sLinkPesquisaCertificado');
    const url = linkPesquisaCertificado(tipo, numero);

    if (!url) { $link.addClass('d-none'); return; }

    const usaFormulario = (tipo === 'PEFC' || tipo === 'PEFC-FM');
    $('#sLinkPesquisaCertificadoTexto').text(
        usaFormulario ? 'Pesquisar no formulário do PEFC' : 'Pesquisar certificado no FSC'
    );
    $link.attr('href', url).removeClass('d-none');
}

function gerarFormularioSubRegisto(tipo, d) {
    d = d || {};
    switch (tipo) {
        case 'contacto':
            return `
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label required">Nome</label>
                        <input type="text" class="form-control" id="sNome" value="${escapeAttr(d.Nome)}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Função</label>
                        <input type="text" class="form-control" id="sFuncao" value="${escapeAttr(d.Funcao)}">
                    </div>
                    <div class="col-md-6">
                        <div class="form-check form-switch mt-4">
                            <input class="form-check-input" type="checkbox" id="sPrincipal" ${d.Principal == 1 ? 'checked' : ''}>
                            <label class="form-check-label" for="sPrincipal">Contacto Principal</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Telefone</label>
                        <input type="text" class="form-control" id="sTelefone" value="${escapeAttr(d.Telefone)}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Telemóvel</label>
                        <input type="text" class="form-control" id="sTelemovel" value="${escapeAttr(d.Telemovel)}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control" id="sEmail" value="${escapeAttr(d.Email)}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Observações</label>
                        <textarea class="form-control" id="sObservacoes" rows="2">${escapeHtml(d.Observacoes || '')}</textarea>
                    </div>
                </div>`;

        case 'certificado':
            return `
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label required">Tipo</label>
                        <select class="form-select" id="sTipo">
                            ${['FSC','PEFC','FSC-CW','PEFC-FM','Outro'].map(t =>
                                `<option value="${t}" ${d.Tipo === t ? 'selected' : ''}>${t}</option>`).join('')}
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label required">Nº Certificado</label>
                        <input type="text" class="form-control" id="sNumeroCertificado" value="${escapeAttr(d.NumeroCertificado)}">
                    </div>
                    <div class="col-12">
                        <a href="#" target="_blank" rel="noopener" id="sLinkPesquisaCertificado" class="small d-none">
                            <i class="bi bi-search"></i> <span id="sLinkPesquisaCertificadoTexto"></span>
                        </a>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Entidade Emissora</label>
                        <input type="text" class="form-control" id="sEntidadeEmissora" value="${escapeAttr(d.EntidadeEmissora)}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Data de Emissão</label>
                        <input type="date" class="form-control" id="sDataEmissao" value="${formatarDataInput(d.DataEmissao)}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Data de Validade</label>
                        <input type="date" class="form-control" id="sDataValidade" value="${formatarDataInput(d.DataValidade)}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Estado</label>
                        <select class="form-select" id="sEstado">
                            ${['Válido','Expirado','Suspenso','Cancelado'].map(e =>
                                `<option value="${e}" ${(d.Estado || 'Válido') === e ? 'selected' : ''}>${e}</option>`).join('')}
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Ficheiro (PDF / imagem)</label>
                        <input type="file" class="form-control" id="sFicheiro" accept=".pdf,.jpg,.jpeg,.png">
                        ${d.Ficheiro ? `<div class="form-text">Atual: ${escapeHtml(d.Ficheiro)}</div>` : ''}
                        <input type="hidden" id="sFicheiroExistente" value="${escapeAttr(d.Ficheiro)}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Observações</label>
                        <textarea class="form-control" id="sObservacoes" rows="2">${escapeHtml(d.Observacoes || '')}</textarea>
                    </div>
                </div>`;

        case 'preco':
            return `
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Espécie</label>
                        <input type="text" class="form-control" id="sEspecie" value="${escapeAttr(d.Especie)}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Qualidade</label>
                        <input type="text" class="form-control" id="sQualidade" value="${escapeAttr(d.Qualidade)}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Diâmetro Mín.</label>
                        <input type="number" step="0.01" class="form-control" id="sDiametroMin" value="${d.DiametroMin ?? ''}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Diâmetro Máx.</label>
                        <input type="number" step="0.01" class="form-control" id="sDiametroMax" value="${d.DiametroMax ?? ''}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Comprimento Mín.</label>
                        <input type="number" step="0.01" class="form-control" id="sComprimentoMin" value="${d.ComprimentoMin ?? ''}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Comprimento Máx.</label>
                        <input type="number" step="0.01" class="form-control" id="sComprimentoMax" value="${d.ComprimentoMax ?? ''}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Certificação</label>
                        <select class="form-select" id="sCertificacao">
                            ${['Normal','FSC','PEFC'].map(c =>
                                `<option value="${c}" ${(d.Certificacao || 'Normal') === c ? 'selected' : ''}>${c}</option>`).join('')}
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Unidade</label>
                        <select class="form-select" id="sUnidade">
                            ${['m3','Ton','Unidade'].map(u =>
                                `<option value="${u}" ${(d.Unidade || 'm3') === u ? 'selected' : ''}>${u}</option>`).join('')}
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required">Preço (€)</label>
                        <input type="number" step="0.01" class="form-control" id="sPreco" value="${d.Preco ?? ''}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Data Início</label>
                        <input type="date" class="form-control" id="sDataInicio" value="${formatarDataInput(d.DataInicio)}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Data Fim</label>
                        <input type="date" class="form-control" id="sDataFim" value="${formatarDataInput(d.DataFim)}">
                    </div>
                    <div class="col-md-4">
                        <div class="form-check form-switch mt-4">
                            <input class="form-check-input" type="checkbox" id="sAtivo" ${d.Ativo === undefined || d.Ativo == 1 ? 'checked' : ''}>
                            <label class="form-check-label" for="sAtivo">Ativo</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Observações</label>
                        <textarea class="form-control" id="sObservacoes" rows="2">${escapeHtml(d.Observacoes || '')}</textarea>
                    </div>
                </div>`;

        case 'documento':
            return `
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Tipo</label>
                        <input type="text" class="form-control" id="sTipo" value="${escapeAttr(d.Tipo)}" placeholder="Ex: Contrato, Ficha Técnica...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Nome do Documento</label>
                        <input type="text" class="form-control" id="sNomeDocumento" value="${escapeAttr(d.NomeDocumento)}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Data do Documento</label>
                        <input type="date" class="form-control" id="sDataDocumento" value="${formatarDataInput(d.DataDocumento)}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Ficheiro</label>
                        <input type="file" class="form-control" id="sFicheiro">
                        ${d.Ficheiro ? `<div class="form-text">Atual: ${escapeHtml(d.Ficheiro)}</div>` : ''}
                        <input type="hidden" id="sFicheiroExistente" value="${escapeAttr(d.Ficheiro)}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Observações</label>
                        <textarea class="form-control" id="sObservacoes" rows="2">${escapeHtml(d.Observacoes || '')}</textarea>
                    </div>
                </div>`;

        case 'codigo_externo':
            return `
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label required">Código Externo</label>
                        <input type="text" class="form-control" id="sCodigoExterno" value="${escapeAttr(d.CodigoExterno)}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Observações</label>
                        <textarea class="form-control" id="sObservacoes" rows="2">${escapeHtml(d.Observacoes || '')}</textarea>
                    </div>
                </div>`;

        default:
            return '';
    }
}

function guardarSubRegisto() {
    const { tipo, id } = subRegistoAtual;
    const usaFicheiro = (tipo === 'certificado' || tipo === 'documento');

    let dados = { action: 'save_' + tipo, FornecedorID: fornecedorAtualID };

    switch (tipo) {
        case 'contacto':
            if (!$('#sNome').val().trim()) { alert('O nome do contacto é obrigatório.'); return; }
            Object.assign(dados, {
                ContactoID: id || 0,
                Nome: $('#sNome').val().trim(),
                Funcao: $('#sFuncao').val().trim(),
                Telefone: $('#sTelefone').val().trim(),
                Telemovel: $('#sTelemovel').val().trim(),
                Email: $('#sEmail').val().trim(),
                Principal: $('#sPrincipal').is(':checked') ? 1 : 0,
                Observacoes: $('#sObservacoes').val().trim()
            });
            break;
        case 'certificado':
            if (!$('#sNumeroCertificado').val().trim()) { alert('O número do certificado é obrigatório.'); return; }
            Object.assign(dados, {
                CertificadoID: id || 0,
                Tipo: $('#sTipo').val(),
                NumeroCertificado: $('#sNumeroCertificado').val().trim(),
                EntidadeEmissora: $('#sEntidadeEmissora').val().trim(),
                DataEmissao: $('#sDataEmissao').val(),
                DataValidade: $('#sDataValidade').val(),
                Estado: $('#sEstado').val(),
                FicheiroExistente: $('#sFicheiroExistente').val(),
                Observacoes: $('#sObservacoes').val().trim()
            });
            break;
        case 'preco':
            if (!$('#sPreco').val()) { alert('O preço é obrigatório.'); return; }
            Object.assign(dados, {
                PrecoID: id || 0,
                Especie: $('#sEspecie').val().trim(),
                Qualidade: $('#sQualidade').val().trim(),
                DiametroMin: $('#sDiametroMin').val(),
                DiametroMax: $('#sDiametroMax').val(),
                ComprimentoMin: $('#sComprimentoMin').val(),
                ComprimentoMax: $('#sComprimentoMax').val(),
                Certificacao: $('#sCertificacao').val(),
                Unidade: $('#sUnidade').val(),
                Preco: $('#sPreco').val(),
                DataInicio: $('#sDataInicio').val(),
                DataFim: $('#sDataFim').val(),
                Ativo: $('#sAtivo').is(':checked') ? 1 : 0,
                Observacoes: $('#sObservacoes').val().trim()
            });
            break;
        case 'documento':
            Object.assign(dados, {
                DocumentoID: id || 0,
                Tipo: $('#sTipo').val().trim(),
                NomeDocumento: $('#sNomeDocumento').val().trim(),
                DataDocumento: $('#sDataDocumento').val(),
                FicheiroExistente: $('#sFicheiroExistente').val(),
                Observacoes: $('#sObservacoes').val().trim()
            });
            break;
        case 'codigo_externo':
            if (!$('#sCodigoExterno').val().trim()) {
                alert('Código Externo é obrigatório.');
                return;
            }
            Object.assign(dados, {
                CodigoID: id || 0,
                CodigoExterno: $('#sCodigoExterno').val().trim(),
                Observacoes: $('#sObservacoes').val().trim()
            });
            break;
    }

    if (usaFicheiro) {
        const formData = new FormData();
        Object.entries(dados).forEach(([k, v]) => formData.append(k, v));
        const inputFicheiro = document.getElementById('sFicheiro');
        if (inputFicheiro && inputFicheiro.files.length > 0) {
            formData.append('Ficheiro', inputFicheiro.files[0]);
        }
        $.ajax({
            url: AJAX_URL, type: 'POST', data: formData, processData: false, contentType: false, dataType: 'json'
        }).done(resp => finalizarGuardarSubRegisto(resp, tipo)).fail(erroAjaxGenerico);
    } else {
        $.post(AJAX_URL, dados, resp => finalizarGuardarSubRegisto(resp, tipo), 'json').fail(erroAjaxGenerico);
    }
}

function finalizarGuardarSubRegisto(resp, tipo) {
    if (!resp.success) { alert(resp.error || 'Erro ao guardar registo.'); return; }
    modalSubRegisto.hide();
    if (tipo === 'contacto') carregarContactos();
    if (tipo === 'certificado') carregarCertificados();
    if (tipo === 'preco') carregarPrecos();
    if (tipo === 'documento') carregarDocumentos();
    if (tipo === 'codigo_externo') abrirEditarFornecedor(fornecedorAtualID); // recarrega para atualizar lista de códigos
}

function eliminarSubRegisto(tipo, id) {
    if (!confirm('Eliminar este registo?')) return;
    $.post(AJAX_URL, { action: 'delete_' + tipo, id }, function (resp) {
        if (!resp.success) { alert(resp.error || 'Erro ao eliminar.'); return; }
        if (tipo === 'contacto') carregarContactos();
        if (tipo === 'certificado') carregarCertificados();
        if (tipo === 'preco') carregarPrecos();
        if (tipo === 'documento') carregarDocumentos();
        if (tipo === 'codigo_externo') abrirEditarFornecedor(fornecedorAtualID);
    }, 'json');
}

function erroAjaxGenerico(xhr) {
    alert('Erro de comunicação com o servidor: ' + xhr.status);
}

/* ==================== UTILITÁRIOS ==================== */

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

function escapeAttr(str) {
    return escapeHtml(str);
}

function formatarData(dataStr) {
    if (!dataStr) return '';
    const d = new Date(dataStr);
    if (isNaN(d.getTime())) return dataStr;
    return d.toLocaleDateString('pt-PT');
}

function formatarDataInput(dataStr) {
    if (!dataStr) return '';
    // aceita "YYYY-MM-DD" ou "YYYY-MM-DD HH:MM:SS"
    return String(dataStr).substring(0, 10);
}