<?php
require_once "config.php";
checkAuth();

// ---------------------------------------------------------------------------
// Fábricas e linhas (tbllinha.fabrica -> tblsites), usadas para escolher de que
// linhas cada OPERADOR recebe mensagens.
// Devolve: [ fabricaID => ['nome' => 'Fábrica 1', 'linhas' => [linhaID => 'Linha 1', ...]], ... ]
// ---------------------------------------------------------------------------
function carregarFabricas($link) {
    $res = false;
    try {
        $res = $link->query(
            "SELECT l.linhaID, l.linha, l.fabrica, s.site AS fabrica_nome
             FROM tbllinha l
             LEFT JOIN tblsites s ON s.siteID = l.fabrica
             ORDER BY l.fabrica, l.linhaID"
        );
    } catch (Throwable $e) {
        $res = false;
    }
    if (!$res) { // sem o nome da fábrica, mas a página continua a funcionar
        $res = $link->query("SELECT linhaID, linha, fabrica, NULL AS fabrica_nome FROM tbllinha ORDER BY fabrica, linhaID");
    }

    $fabricas = [];
    while ($r = $res->fetch_assoc()) {
        $f = (int) $r['fabrica'];
        if (!isset($fabricas[$f])) {
            $fabricas[$f] = ['nome' => $r['fabrica_nome'] ?: "Fábrica {$f}", 'linhas' => []];
        }
        $fabricas[$f]['linhas'][(int) $r['linhaID']] = $r['linha'];
    }
    return $fabricas;
}

$fabricas = carregarFabricas($link);
$linhasValidas = [];
foreach ($fabricas as $f) {
    foreach ($f['linhas'] as $lid => $nome) {
        $linhasValidas[$lid] = true;
    }
}

function executarOuFalhar($stmt) {
    if (!$stmt->execute()) {
        throw new mysqli_sql_exception($stmt->error, $stmt->errno);
    }
}

// --- Backend AJAX (a própria página trata os pedidos de guardar/toggle) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Colunas de checkbox válidas (mensagens de GRUPO) — nunca usar o valor de $_POST diretamente num SQL
    $colunasValidas = ['MsgATerminar', 'MsgTerminou'];

    switch ($_POST['action']) {

        case 'toggle':
            $id = (int) $_POST['id'];
            $coluna = $_POST['coluna'] ?? '';
            $valor = (int) $_POST['valor'] ? 1 : 0;

            if (!in_array($coluna, $colunasValidas, true)) {
                echo json_encode(['ok' => false, 'erro' => 'Coluna inválida']);
                exit;
            }

            $sql = "UPDATE tblcontactos SET {$coluna} = ? WHERE ContactoID = ?";
            $stmt = $link->prepare($sql);
            $stmt->bind_param("ii", $valor, $id);
            $ok = $stmt->execute();
            $stmt->close();

            echo json_encode(['ok' => $ok]);
            exit;

        case 'guardar':
            $id     = (int) ($_POST['id'] ?? 0);
            $chave  = trim($_POST['chave'] ?? '');
            $nome   = trim($_POST['nome'] ?? '');
            $indicativo = trim($_POST['indicativo'] ?? '');
            $numero     = trim($_POST['numero'] ?? '');
            $tipo   = (($_POST['tipo'] ?? 'grupo') === 'operador') ? 'operador' : 'grupo';

            if ($chave === '' || $nome === '' || $numero === '') {
                echo json_encode(['ok' => false, 'erro' => 'Preenche Chave, Nome e Número.']);
                exit;
            }

            if ($indicativo === 'raw') {
                // Grupo ou ID completo (ex: xxxx@g.us, xxxx@lid)
                if (strpos($numero, '@') === false) {
                    echo json_encode(['ok' => false, 'erro' => 'O ID completo deve terminar em @g.us, @lid ou @c.us.']);
                    exit;
                }
                $chatid = $numero;
            } else {
                // Telemóvel: indicativo + número, só dígitos, formato 351912345678@c.us
                $digitosNumero = ltrim(preg_replace('/\D/', '', $numero), '0');
                $digitosInd    = preg_replace('/\D/', '', $indicativo);
                $total = strlen($digitosInd . $digitosNumero);
                if ($digitosInd === '' || $digitosNumero === '' || $total < 8 || $total > 15) {
                    echo json_encode(['ok' => false, 'erro' => 'Número inválido.']);
                    exit;
                }
                $chatid = $digitosInd . $digitosNumero . '@c.us';
            }

            // Operador: tem de ter pelo menos uma linha (a fábrica decorre da linha)
            $linhasSel = [];
            if ($tipo === 'operador') {
                foreach ((array) ($_POST['linhas'] ?? []) as $l) {
                    $l = (int) $l;
                    if (isset($linhasValidas[$l])) {
                        $linhasSel[$l] = $l;
                    }
                }
                if (empty($linhasSel)) {
                    echo json_encode(['ok' => false, 'erro' => 'Escolhe pelo menos uma linha para o operador.']);
                    exit;
                }
            }

            try {
                $link->begin_transaction();

                if ($id > 0) {
                    $stmt = $link->prepare("UPDATE tblcontactos SET Chave = ?, Nome = ?, ChatId = ?, Tipo = ? WHERE ContactoID = ?");
                    $stmt->bind_param("ssssi", $chave, $nome, $chatid, $tipo, $id);
                    executarOuFalhar($stmt);
                    $stmt->close();
                    $novoId = $id;
                } else {
                    $stmt = $link->prepare("INSERT INTO tblcontactos (Chave, Nome, ChatId, Tipo) VALUES (?, ?, ?, ?)");
                    $stmt->bind_param("ssss", $chave, $nome, $chatid, $tipo);
                    executarOuFalhar($stmt);
                    $novoId = $link->insert_id;
                    $stmt->close();
                }

                // Linhas do operador: substitui sempre pelo conjunto escolhido (grupo fica sem linhas)
                $stmt = $link->prepare("DELETE FROM tblcontactoslinhas WHERE ContactoID = ?");
                $stmt->bind_param("i", $novoId);
                executarOuFalhar($stmt);
                $stmt->close();

                if (!empty($linhasSel)) {
                    $stmt = $link->prepare("INSERT INTO tblcontactoslinhas (ContactoID, LinhaID) VALUES (?, ?)");
                    foreach ($linhasSel as $lid) {
                        $stmt->bind_param("ii", $novoId, $lid);
                        executarOuFalhar($stmt);
                    }
                    $stmt->close();
                }

                $link->commit();
                echo json_encode(['ok' => true, 'erro' => null, 'id' => $novoId]);
            } catch (Throwable $e) {
                $link->rollback();
                $erro = ((int) $e->getCode() === 1062)
                    ? 'Já existe um contacto com essa Chave.'
                    : 'Erro ao guardar: ' . $e->getMessage();
                echo json_encode(['ok' => false, 'erro' => $erro]);
            }
            exit;

        case 'eliminar':
            $id = (int) $_POST['id'];
            $sql = "UPDATE tblcontactos SET Ativo = 0 WHERE ContactoID = ?";
            $stmt = $link->prepare($sql);
            $stmt->bind_param("i", $id);
            $ok = $stmt->execute();
            $stmt->close();

            echo json_encode(['ok' => $ok]);
            exit;
    }

    echo json_encode(['ok' => false, 'erro' => 'Ação desconhecida']);
    exit;
}

// --- Dados para a página ---
$contactos = [];
$resultado = $link->query(
    "SELECT ContactoID, Chave, Nome, ChatId, Tipo, MsgATerminar, MsgTerminou
     FROM tblcontactos
     WHERE Ativo = 1
     ORDER BY Nome"
);
while ($row = $resultado->fetch_assoc()) {
    $contactos[] = $row;
}

// Linhas de cada operador: [ContactoID => [LinhaID, ...]]
$linhasPorContacto = [];
$resultado = $link->query("SELECT ContactoID, LinhaID FROM tblcontactoslinhas");
while ($row = $resultado->fetch_assoc()) {
    $linhasPorContacto[(int) $row['ContactoID']][] = (int) $row['LinhaID'];
}

// Texto "Fábrica 1: Linha 1, Linha 3 · Fábrica 2: todas as linhas" para a tabela
function resumoLinhas($fabricas, $ids) {
    $partes = [];
    foreach ($fabricas as $f) {
        $escolhidas = [];
        foreach ($f['linhas'] as $lid => $nomeLinha) {
            if (in_array($lid, $ids, true)) {
                $escolhidas[] = $nomeLinha;
            }
        }
        if (empty($escolhidas)) continue;
        $texto = count($escolhidas) === count($f['linhas']) ? 'todas as linhas' : implode(', ', $escolhidas);
        $partes[] = htmlspecialchars($f['nome']) . ': ' . htmlspecialchars($texto);
    }
    return empty($partes) ? '<span class="text-danger">sem linhas</span>' : implode(' · ', $partes);
}
?>
<!doctype html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <meta charset="utf-8">
    <title>Gestão de Contactos WhatsApp</title>
</head>
<body>
    <?php include "menu.php"; ?>
    <div class="container">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h1 class="h3 mb-0">Contactos WhatsApp</h1>
            <button type="button" class="btn btn-primary" id="btnNovoContacto">+ Novo contacto</button>
        </div>

        <p class="text-muted small mb-3">
            <strong>Grupo</strong>: mensagens por carga (com cliente) — um aviso quando faltam 5 malotes e outro quando a carga termina.<br>
            <strong>Operador</strong>: mensagens por medida (sem cliente) — avisos quando faltam 5 malotes, quando faltam 2 e quando a medida termina,
            apenas das fábricas/linhas escolhidas.
        </p>

        <div id="alertaGeral" class="alert d-none" role="alert"></div>

        <div class="table-container">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th rowspan="2" class="align-middle">Nome</th>
                        <th rowspan="2" class="align-middle">Tipo</th>
                        <th colspan="2" class="text-center">Grupo: mensagens da carga</th>
                        <th rowspan="2" class="align-middle">Operador: fábricas e linhas</th>
                        <th rowspan="2" class="text-center align-middle">Remover</th>
                    </tr>
                    <tr>
                        <th class="text-center">Faltam 5</th>
                        <th class="text-center">Terminou</th>
                    </tr>
                </thead>
                <tbody id="corpoTabela">
                    <?php foreach ($contactos as $c):
                        $cid = (int) $c['ContactoID'];
                        $ehOperador = ($c['Tipo'] === 'operador');
                        $idsLinhas = $linhasPorContacto[$cid] ?? [];
                    ?>
                    <tr data-id="<?= $cid ?>">
                        <td>
                            <a href="#"
                            class="link-primeiro-nome"
                            data-id="<?= $cid ?>"
                            data-chave="<?= htmlspecialchars($c['Chave']) ?>"
                            data-nome="<?= htmlspecialchars($c['Nome']) ?>"
                            data-chatid="<?= htmlspecialchars($c['ChatId']) ?>"
                            data-tipo="<?= $ehOperador ? 'operador' : 'grupo' ?>"
                            data-linhas="<?= htmlspecialchars(json_encode($idsLinhas)) ?>">
                                <?= htmlspecialchars($c['Nome']) ?>
                            </a>
                        </td>
                        <td>
                            <?php if ($ehOperador): ?>
                                <span class="badge bg-info text-dark">Operador</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Grupo</span>
                            <?php endif; ?>
                        </td>
                        <?php if ($ehOperador): ?>
                            <td colspan="2" class="text-center text-muted">—</td>
                            <td><?= resumoLinhas($fabricas, $idsLinhas) ?></td>
                        <?php else: ?>
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input chk-tipo" data-coluna="MsgATerminar" <?= $c['MsgATerminar'] ? 'checked' : '' ?>>
                            </td>
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input chk-tipo" data-coluna="MsgTerminou" <?= $c['MsgTerminou'] ? 'checked' : '' ?>>
                            </td>
                            <td class="text-muted">—</td>
                        <?php endif; ?>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger btn-eliminar">Remover</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal: criar/editar contacto -->
    <div class="modal fade" id="modalContacto" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="formContacto">
                    <div class="modal-header">
                        <h5 class="modal-title" id="tituloModal">Contacto</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="campoId" name="id" value="0">
                        <div class="mb-3">
                            <label class="form-label">Chave</label>
                            <input type="text" class="form-control" id="campoChave" name="chave" required>
                            <div class="form-text">Identificador interno (livre), ex: "grupo1" ou "joao_silva".</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Nome</label>
                            <input type="text" class="form-control" id="campoNome" name="nome" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Número WhatsApp</label>
                            <div class="input-group">
                                <select class="form-select flex-grow-0" style="width:auto" id="campoIndicativo" name="indicativo">
                                    <option value="351">+351 (PT)</option>
                                    <option value="34">+34 (ES)</option>
                                    <option value="33">+33 (FR)</option>
                                    <option value="44">+44 (UK)</option>
                                    <option value="49">+49 (DE)</option>
                                    <option value="55">+55 (BR)</option>
                                    <option value="1">+1 (US/CA)</option>
                                    <option value="raw">Outro (grupo / ID completo)</option>
                                </select>
                                <input type="text" class="form-control" id="campoNumero" name="numero" placeholder="912345678" required>
                            </div>
                            <div class="form-text" id="ajudaNumero">Só o número, sem indicativo nem espaços. É guardado como 351912345678@c.us.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Tipo de contacto</label>
                            <div class="btn-group w-100" role="group">
                                <input type="radio" class="btn-check" name="tipo" id="tipoGrupo" value="grupo" checked>
                                <label class="btn btn-outline-primary" for="tipoGrupo">Grupo</label>
                                <input type="radio" class="btn-check" name="tipo" id="tipoOperador" value="operador">
                                <label class="btn btn-outline-primary" for="tipoOperador">Operador</label>
                            </div>
                            <div class="form-text" id="ajudaTipo"></div>
                        </div>

                        <!-- Só para operadores: fábricas e linhas de que recebe mensagens -->
                        <div class="mb-3 d-none" id="blocoLinhas">
                            <label class="form-label">Recebe mensagens das linhas</label>
                            <?php if (empty($fabricas)): ?>
                                <div class="text-danger small">Não há linhas configuradas (tbllinha).</div>
                            <?php endif; ?>
                            <?php foreach ($fabricas as $fid => $f): ?>
                            <div class="border rounded p-2 mb-2 bloco-fabrica" data-fabrica="<?= (int) $fid ?>">
                                <div class="form-check fw-semibold">
                                    <input class="form-check-input chk-fabrica" type="checkbox" id="fab<?= (int) $fid ?>" data-fabrica="<?= (int) $fid ?>">
                                    <label class="form-check-label" for="fab<?= (int) $fid ?>"><?= htmlspecialchars($f['nome']) ?></label>
                                </div>
                                <div class="ms-4 d-flex flex-wrap gap-3">
                                    <?php foreach ($f['linhas'] as $lid => $nomeLinha): ?>
                                    <div class="form-check">
                                        <input class="form-check-input chk-linha" type="checkbox" id="lin<?= (int) $lid ?>"
                                               value="<?= (int) $lid ?>" data-fabrica="<?= (int) $fid ?>">
                                        <label class="form-check-label" for="lin<?= (int) $lid ?>"><?= htmlspecialchars($nomeLinha) ?></label>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            <div class="form-text">Marca a fábrica para escolher todas as suas linhas, ou só as linhas pretendidas.</div>
                        </div>

                        <div id="erroModal" class="text-danger small d-none"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    $(function () {
        var modalContacto = new bootstrap.Modal(document.getElementById('modalContacto'));

        function mostrarAlerta(texto, tipo) {
            $('#alertaGeral')
                .removeClass('d-none alert-success alert-danger')
                .addClass('alert-' + tipo)
                .text(texto);
            setTimeout(function () { $('#alertaGeral').addClass('d-none'); }, 4000);
        }

        // Ajusta o texto de ajuda/placeholder consoante seja telemóvel ou ID completo (grupo)
        function atualizarModoNumero() {
            var raw = $('#campoIndicativo').val() === 'raw';
            $('#campoNumero').attr('placeholder', raw ? 'xxxxxxxxxx@g.us' : '912345678');
            $('#ajudaNumero').text(raw
                ? 'ID completo do WhatsApp, ex: xxxxxxxxxx@g.us (grupo) ou xxxxxxxxxx@lid.'
                : 'Só o número, sem indicativo nem espaços. É guardado como 351912345678@c.us.');
        }
        $('#campoIndicativo').on('change', atualizarModoNumero);

        // Grupo / Operador: mostra ou esconde a escolha de fábricas e linhas
        function tipoAtual() {
            return $('input[name="tipo"]:checked').val();
        }
        function atualizarTipo() {
            var operador = tipoAtual() === 'operador';
            $('#blocoLinhas').toggleClass('d-none', !operador);
            $('#ajudaTipo').text(operador
                ? 'Recebe avisos por medida (faltam 5, faltam 2 e terminou), sem o cliente, apenas das linhas escolhidas.'
                : 'Recebe avisos por carga, com cliente (faltam 5 malotes e carga terminada), conforme as caixas da tabela.');
        }
        $('input[name="tipo"]').on('change', atualizarTipo);

        // A caixa da fábrica reflete as suas linhas (marcada / parcial / vazia)
        function sincronizarFabricas() {
            $('.bloco-fabrica').each(function () {
                var $linhas = $(this).find('.chk-linha');
                var marcadas = $linhas.filter(':checked').length;
                var $fab = $(this).find('.chk-fabrica');
                $fab.prop('checked', marcadas > 0 && marcadas === $linhas.length);
                $fab.prop('indeterminate', marcadas > 0 && marcadas < $linhas.length);
            });
        }
        $('#blocoLinhas').on('change', '.chk-fabrica', function () {
            $('.chk-linha[data-fabrica="' + $(this).data('fabrica') + '"]').prop('checked', this.checked);
            sincronizarFabricas();
        });
        $('#blocoLinhas').on('change', '.chk-linha', sincronizarFabricas);

        function marcarLinhas(ids) {
            $('.chk-linha').prop('checked', false);
            (ids || []).forEach(function (id) {
                $('.chk-linha[value="' + id + '"]').prop('checked', true);
            });
            sincronizarFabricas();
        }

        // Separa um ChatId guardado (ex: 351912345678@c.us) em indicativo + número
        function preencherNumero(chatId) {
            var m = chatId.match(/^(\d+)@c\.us$/);
            if (m) {
                var digitos = m[1];
                var indicativos = $('#campoIndicativo option').map(function () { return this.value; }).get()
                    .filter(function (v) { return v !== 'raw'; })
                    .sort(function (a, b) { return b.length - a.length; }); // prefixo mais longo primeiro
                for (var i = 0; i < indicativos.length; i++) {
                    if (digitos.indexOf(indicativos[i]) === 0) {
                        $('#campoIndicativo').val(indicativos[i]);
                        $('#campoNumero').val(digitos.substring(indicativos[i].length));
                        atualizarModoNumero();
                        return;
                    }
                }
            }
            // Grupo, @lid, ou indicativo que não está na lista → mostra o ID completo
            $('#campoIndicativo').val('raw');
            $('#campoNumero').val(chatId);
            atualizarModoNumero();
        }

        // Toggle de checkboxes: guarda de imediato via AJAX
        $('#corpoTabela').on('change', '.chk-tipo', function () {
            var $chk = $(this);
            var $linha = $chk.closest('tr');

            $.post('', {
                action: 'toggle',
                id: $linha.data('id'),
                coluna: $chk.data('coluna'),
                valor: $chk.is(':checked') ? 1 : 0
            }, null, 'json').done(function (resp) {
                if (!resp.ok) {
                    $chk.prop('checked', !$chk.is(':checked')); // reverte se falhar
                    mostrarAlerta(resp.erro || 'Não foi possível guardar.', 'danger');
                }
            }).fail(function () {
                $chk.prop('checked', !$chk.is(':checked'));
                mostrarAlerta('Erro de comunicação com o servidor.', 'danger');
            });
        });

        // Abrir modal para editar (clique no nome)
        $('#corpoTabela').on('click', '.link-primeiro-nome', function (e) {
            e.preventDefault();
            var $link = $(this);

            $('#tituloModal').text('Editar contacto');
            $('#campoId').val($link.data('id'));
            $('#campoChave').val($link.data('chave'));
            $('#campoNome').val($link.data('nome'));
            preencherNumero(String($link.data('chatid')));
            $('#tipoOperador').prop('checked', $link.data('tipo') === 'operador');
            $('#tipoGrupo').prop('checked', $link.data('tipo') !== 'operador');
            marcarLinhas($link.data('linhas'));
            atualizarTipo();
            $('#erroModal').addClass('d-none');

            modalContacto.show();
        });

        // Abrir modal para novo contacto
        $('#btnNovoContacto').on('click', function () {
            $('#tituloModal').text('Novo contacto');
            $('#formContacto')[0].reset();
            atualizarModoNumero();
            marcarLinhas([]);
            atualizarTipo();
            $('#campoId').val(0);
            $('#erroModal').addClass('d-none');

            modalContacto.show();
        });

        // Guardar (criar ou editar)
        $('#formContacto').on('submit', function (e) {
            e.preventDefault();

            var linhas = $('.chk-linha:checked').map(function () { return this.value; }).get();
            if (tipoAtual() === 'operador' && linhas.length === 0) {
                $('#erroModal').removeClass('d-none').text('Escolhe pelo menos uma linha para o operador.');
                return;
            }

            $.post('', {
                action: 'guardar',
                id: $('#campoId').val(),
                chave: $('#campoChave').val(),
                nome: $('#campoNome').val(),
                indicativo: $('#campoIndicativo').val(),
                numero: $('#campoNumero').val(),
                tipo: tipoAtual(),
                linhas: tipoAtual() === 'operador' ? linhas : []
            }, null, 'json').done(function (resp) {
                if (resp.ok) {
                    modalContacto.hide();
                    location.reload(); // forma simples de refletir criação/edição na tabela
                } else {
                    $('#erroModal').removeClass('d-none').text(resp.erro || 'Erro ao guardar.');
                }
            }).fail(function () {
                $('#erroModal').removeClass('d-none').text('Erro de comunicação com o servidor.');
            });
        });

        // Remover (desativa, não apaga fisicamente)
        $('#corpoTabela').on('click', '.btn-eliminar', function () {
            if (!confirm('Remover este contacto?')) return;

            var $linha = $(this).closest('tr');

            $.post('', {
                action: 'eliminar',
                id: $linha.data('id')
            }, null, 'json').done(function (resp) {
                if (resp.ok) {
                    $linha.remove();
                } else {
                    mostrarAlerta(resp.erro || 'Não foi possível remover.', 'danger');
                }
            }).fail(function () {
                mostrarAlerta('Erro de comunicação com o servidor.', 'danger');
            });
        });

        atualizarTipo();
    });
    </script>
</body>
</html>
