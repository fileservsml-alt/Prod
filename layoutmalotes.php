<?php
// Initialize the session
require_once "config.php";
checkAuth();

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <style>
        .card-container { display: flex; gap: 15px; }
        .card-flex { flex: 1; min-width: 0; }
        .card-single { flex: 0 0 auto; width: auto; }
        .hidden { display: none; }
        .result-box {
            margin-top: 0;
            padding: 10px;
            background-color: var(--superficie-2);
            border-radius: 5px;
            border: 1px solid var(--borda);
        }
        body { margin: 0; padding: 0; background: var(--fundo); overflow-x: hidden; overflow-y: auto; }
        #canvas-container { display: flex; justify-content: center; margin-top: 0; overflow-x: auto; }
        canvas { background: var(--superficie); max-width: 100%; height: auto; border: 1px solid var(--borda); }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>
    <div class="container">
        <h2>Peças Malotes</h2>

        <div class="row mb-3 align-items-end">
            <div class="form-group col-md-3">
                <label><b>Tipo de Malote</b></label>
                <select name="type" id="maloteType" class="form-control">
                    <option value="1" selected>Malote Simples</option>
                    <option value="2">Malote Duplo (Barrotes)</option>
                    <option value="3">Malote Triplo (Curta)</option>
                </select>
            </div>

            <!-- Regras do malote / tratamento HT -->
            <div class="col-md-9">
                <div class="card border-secondary shadow-sm rounded px-2 py-1">
                    <div class="d-flex align-items-center flex-wrap" style="gap: 12px;">
                        <small class="fw-bold text-nowrap">Regras HT</small>
                        <div class="d-flex align-items-center" style="gap: 6px;">
                            <label class="small mb-0 text-nowrap">Altura máx. (mm)</label>
                            <input type="number" id="maxHeight" class="form-control form-control-sm calc-field" style="width: 80px;" value="1280">
                        </div>
                        <div class="d-flex align-items-center" style="gap: 6px;">
                            <label class="small mb-0 text-nowrap">Profundidade (mm)</label>
                            <input type="number" id="maloteWidth" class="form-control form-control-sm calc-field" style="width: 110px;" placeholder="= trav.">
                        </div>
                        <div class="d-flex align-items-center" style="gap: 6px;">
                            <label class="small mb-0 text-nowrap">Peças/camada</label>
                            <input type="number" id="stackN" class="form-control form-control-sm calc-field" style="width: 100px;" min="1" placeholder="auto">
                        </div>
                        <div class="d-flex align-items-center" style="gap: 6px;">
                            <label class="small mb-0 text-nowrap">Base (mm)</label>
                            <input type="number" id="baseH" class="form-control form-control-sm calc-field" style="width: 80px;" value="91">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-container" id="cardsContainer">
            <div class="card border-secondary text-center shadow p-2 rounded card-flex" id="pecasSection">
                <h5>Peças</h5>
                <div class="row">
                    <div class="form-group col"><label><b>Comprimento (mm)</b></label></div>
                    <div class="form-group col"><label><b>Largura (mm)</b></label></div>
                    <div class="form-group col"><label><b>Espessura (mm)</b></label></div>
                </div>
                <div class="row text-center">
                    <div class="form-group col p-2">
                        <input type="number" name="part_length" class="form-control calc-field" value="1200">
                    </div>
                    <div class="form-group col p-2">
                        <input type="number" name="part_width" class="form-control calc-field" value="88">
                    </div>
                    <div class="form-group col p-2">
                        <input type="number" name="part_thick" class="form-control calc-field" value="13">
                    </div>
                </div>
            </div>
            <div class="card border-secondary text-center shadow p-2 rounded card-flex" id="travamentosSection">
                <h5>Travamentos</h5>
                <div class="row">
                    <div class="form-group col"><label><b>Comprimento (mm)</b></label></div>
                    <div class="form-group col"><label><b>Largura (mm)</b></label></div>
                    <div class="form-group col"><label><b>Espessura (mm)</b></label></div>
                </div>
                <div class="row text-center">
                    <div class="form-group col p-2">
                        <input type="number" name="trav_length" class="form-control calc-field">
                    </div>
                    <div class="form-group col p-2">
                        <input type="number" name="trav_width" class="form-control calc-field">
                    </div>
                    <div class="form-group col p-2">
                        <input type="number" name="trav_thick" class="form-control calc-field">
                    </div>
                </div>
            </div>
        </div>

        <!-- Área de resultados -->
        <div class="row mt-4">
            <div class="col-lg-8">
                <div class="text-center mb-2">
                    <div class="btn-group" role="group">
                        <button type="button" class="btn btn-outline-secondary btn-sm view-btn" data-view="front">Vista frontal</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm view-btn active" data-view="3d">Vista 3D</button>
                    </div>
                </div>
                <div id="canvas-container">
                    <canvas id="maloteCanvas"></canvas>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="result-box">
                    <h5>Resultados dos Cálculos</h5>
                    <div id="calculationResults"></div>
                </div>
            </div>
        </div>
    </div>

    <script>
    $(document).ready(function() {
        const canvas = document.getElementById('maloteCanvas');
        const ctx = canvas.getContext('2d');

        // Nº de peças dispostas ao comprimento do malote:
        // Simples e Duplo = 1; Triplo = 2 (como dois malotes, com travamento central comum)
        const ALONG = { 1: 1, 2: 1, 3: 2 };

        // Distância máxima entre travamentos (mm) e recuo das extremidades (% do comprimento)
        const MAX_TRAV_SPACING = 1000;
        const TRAV_INSET = 0.20;

        const COLORS = { base: '#f5aa75', piece: '#f7be96', pieceLine: 'rgba(0,0,0,0.25)', trav: '#ce966e' };

        // Regras HT
        const HT_MAX_STACK = 80;   // empilhamento máximo (mm); peças mais grossas: 1 por camada
        const HT_STACK_LIMIT_THIN = 60; // até aqui, travamento mínimo de 20 mm; acima, 30 mm

        function htRules(T, stackIn) {
            const notes = [];
            let stackN = stackIn;

            if (T > HT_MAX_STACK) {
                stackN = 1;
                if (stackIn > 1) notes.push('Peças com mais de ' + HT_MAX_STACK + ' mm não podem ser empilhadas: 1 peça por camada.');
            } else {
                const maxN = Math.max(1, Math.floor(HT_MAX_STACK / T));
                if (stackN > maxN) {
                    stackN = maxN;
                    notes.push('Empilhamento limitado a ' + HT_MAX_STACK + ' mm: ' + maxN + ' peça(s) por camada.');
                }
            }

            const stackH = stackN * T;
            const minTrav = (T <= HT_MAX_STACK && stackH <= HT_STACK_LIMIT_THIN) ? 20 : 30;
            return { stackN: stackN, stackH: stackH, minTrav: minTrav, notes: notes };
        }

        // Otimização por espessura da peça: nº de peças por camada e nº de peças em cada travamento
        function autoRule(T) {
            if (T < 20)   return { stack: 4, trav: 2 };  // até 19 mm
            if (T <= 20)  return { stack: 3, trav: 1 };  // 20 mm
            if (T <= 40)  return { stack: 2, trav: 1 };  // mais de 20 até 40 mm
            // Acima de 40 mm: sem regra definida -> máximo permitido pela HT, 1 peça no travamento
            return { stack: Math.max(1, Math.floor(HT_MAX_STACK / T)), trav: 1 };
        }

        function num(name) {
            return parseFloat($('input[name="' + name + '"]').val()) || 0;
        }

        function getConfig() {
        const type = parseInt($('#maloteType').val());
        const part = { L: num('part_length'), W: num('part_width'), T: num('part_thick') };

        const auto = part.T ? autoRule(part.T) : { stack: 4, trav: 2 };
        $('#stackN').attr('placeholder', 'automático: ' + auto.stack);
        const stackRaw = parseInt($('#stackN').val());
        const stackIn = stackRaw > 0 ? stackRaw : auto.stack;   // se preencher, prevalece (limitado pela HT)

        const ht = part.T ? htRules(part.T, stackIn) : { stackN: stackIn, stackH: 0, minTrav: 20, notes: [] };

        let trav;
            if (type === 1) {
                // Peças no travamento: as da tabela, ou mais se for preciso para cumprir a espessura mínima HT
                const nP = part.T ? Math.max(auto.trav, Math.ceil(ht.minTrav / part.T)) : auto.trav;
                trav = { L: part.L, W: part.W, T: part.T * nP, unitT: part.T, nP: nP };
            } else {
                // Duplo/triplo: as medidas introduzidas são as de UMA peça do travamento;
                // junta-se o nº de peças necessário para cumprir a espessura mínima HT
                const u = { L: num('trav_length'), W: num('trav_width'), T: num('trav_thick') };
                const nP = u.T ? Math.max(1, Math.ceil(ht.minTrav / u.T)) : 1;
                trav = { L: u.L, W: u.W, T: u.T * nP, unitT: u.T, nP: nP };
            }

        const depthInput = parseFloat($('#maloteWidth').val()) || 0;
        $('#maloteWidth').attr('placeholder', trav.L ? '= ' + trav.L + ' (comp. do travamento)' : '= comprimento do travamento');

        return {
            type: type,
            part: part,
            trav: trav,
            ht: ht,
            maxH: parseFloat($('#maxHeight').val()) || 1280,
            depth: depthInput || trav.L,
            stackN: ht.stackN,
            baseH: parseFloat($('#baseH').val()) || 0
        };
    }

        function adjustLayout() {
            if ($('#maloteType').val() == '1') {
                $('#travamentosSection').addClass('hidden');
                $('#pecasSection').removeClass('card-flex').addClass('card-single');
            } else {
                $('#travamentosSection').removeClass('hidden');
                $('#pecasSection').removeClass('card-single').addClass('card-flex');
                $('#travamentosSection').addClass('card-flex');
            }
        }

        // Calcula a estrutura do malote respeitando a altura máxima
        function computeMalote(c) {
            const isSimples = (c.type === 1);
            const layerH = c.stackN * c.part.T;
            const stH = c.trav.T;
            const along = ALONG[c.type];
            const malLen = along * c.part.L;

            // base + n*camada + (n-1)*travamento <= altura máxima
            const layers = Math.floor((c.maxH - c.baseH + stH) / (layerH + stH));
            const height = layers > 0 ? c.baseH + layers * layerH + (layers - 1) * stH : 0;

            const perRow = Math.max(1, Math.floor(c.depth / c.part.W));
            const perLayer = perRow * along * c.stackN;

            // Posições dos travamentos (centros) ao longo do comprimento
            const inset = c.part.L * TRAV_INSET;
            const positions = [];
            if (along === 1) {
                const nT = Math.max(2, Math.ceil((malLen - 2 * inset) / MAX_TRAV_SPACING) + 1);
                for (let i = 0; i < nT; i++) {
                    positions.push(inset + i * (malLen - 2 * inset) / (nT - 1));
                }
            } else {
                // Duas peças por camada: travamento central comum, extremos recuados.
                // Metade esquerda (do extremo até ao centro) e espelho para a direita.
                const span = c.part.L - inset;
                const n = Math.max(1, Math.ceil(span / MAX_TRAV_SPACING));
                const left = [];
                for (let i = 0; i <= n; i++) left.push(inset + i * span / n); // último = centro
                left.forEach(function(p) { positions.push(p); });
                for (let i = left.length - 2; i >= 0; i--) positions.push(malLen - left[i]);
            }
            const nTrav = positions.length;

            const totalTravs = Math.max(0, layers - 1) * nTrav;
            const basePositions = along === 1
                ? [positions[0], positions[positions.length - 1]]
                : positions.slice();
            const baseTravs = basePositions.length;

            // Peças que compõem cada travamento / cada apoio da base (só no malote simples)
            // Cada uma ocupa a profundidade do malote: nº de peças em série = ceil(profundidade / comprimento da peça)
            const alongDepth = Math.max(1, Math.ceil(c.depth / c.part.L));
            const piecesPerTrav = isSimples ? Math.max(1, Math.round(stH / c.part.T)) * alongDepth : 0;
            const piecesPerBase = isSimples ? Math.max(1, Math.round(c.baseH / c.part.T)) * alongDepth : 0;

            const piecesLayers = layers * perLayer;
            const piecesTrav = totalTravs * piecesPerTrav;
            const piecesBase = baseTravs * piecesPerBase;

            // Peças por travamento / por apoio da base
            // Simples: calculadas acima. Duplo/triplo: nº de peças do travamento (HT) e peças que compõem a altura da base
            const perTrav = isSimples ? piecesPerTrav : 0;
            const perBase = isSimples ? piecesPerBase : 0;

            return {
                isSimples, layerH, stH, along, malLen, layers, height, perRow, perLayer,
                layerDepth: perRow * c.part.W,
                piecesLayers, piecesTrav, piecesBase, perTrav, perBase,
                totalPieces: piecesLayers + piecesTrav + piecesBase,
                nTrav, positions, basePositions, totalTravs, baseTravs
            };
        }

        function validate(c) {
            if (!c.part.L || !c.part.W || !c.part.T) return 'Preencha as medidas das peças.';
            if (!c.depth) return 'Indique o comprimento dos travamentos.';
            if (c.type !== 1) {
                if (!c.trav.L || !c.trav.W || !c.trav.T) return 'Preencha as medidas dos travamentos.';
            }
            return null;
        }

        function drawMalote(c, m) {
            const marginL = 70, marginR = 90, marginT = 40, marginB = 40;
            const s = Math.min(480 / Math.max(c.maxH, m.height), 900 / m.malLen);

            canvas.width = Math.ceil(m.malLen * s + marginL + marginR);
            canvas.height = Math.ceil(c.maxH * s + marginT + marginB);
            ctx.clearRect(0, 0, canvas.width, canvas.height);

            const x0 = marginL;
            const ground = canvas.height - marginB;
            let y = ground;

            function trav(h) {
                ctx.fillStyle = COLORS.trav;
                m.positions.forEach(function(p) {
                    ctx.fillRect(x0 + (p - c.trav.W / 2) * s, y - h * s, c.trav.W * s, h * s);
                });
            }

            // Base
            ctx.fillStyle = COLORS.base;
            m.basePositions.forEach(function(p) {
                ctx.fillRect(x0 + (p - c.trav.W / 2) * s, y - c.baseH * s, c.trav.W * s, c.baseH * s);
            });
            y -= c.baseH * s;

            // Camadas + travamentos
            for (let i = 0; i < m.layers; i++) {
                const h = m.layerH * s;
                ctx.fillStyle = COLORS.piece;
                ctx.fillRect(x0, y - h, m.malLen * s, h);

                // linhas das peças empilhadas
                ctx.strokeStyle = COLORS.pieceLine;
                ctx.lineWidth = 1;
                for (let k = 1; k < c.stackN; k++) {
                    const ly = y - k * c.part.T * s;
                    ctx.beginPath(); ctx.moveTo(x0, ly); ctx.lineTo(x0 + m.malLen * s, ly); ctx.stroke();
                }
                // separação entre peças ao comprimento (duplo/triplo)
                for (let k = 1; k < m.along; k++) {
                    const lx = x0 + k * c.part.L * s;
                    ctx.beginPath(); ctx.moveTo(lx, y); ctx.lineTo(lx, y - h); ctx.stroke();
                }
                y -= h;

                if (i < m.layers - 1) {
                    trav(m.stH);
                    y -= m.stH * s;
                }
            }

            // Linha da altura máxima
            const yMax = ground - m.height * s;
            ctx.setLineDash([6, 4]);
            ctx.strokeStyle = '#000000';
            ctx.lineWidth = 1.5;
            ctx.beginPath(); ctx.moveTo(x0 - 20, yMax); ctx.lineTo(x0 + m.malLen * s + 20, yMax); ctx.stroke();
            ctx.setLineDash([]);

            // Textos
            ctx.font = '13px sans-serif';
            ctx.fillStyle = '#212529';
            const yTop = ground - m.height * s;
            ctx.fillText(Math.round(m.height) + ' mm', x0 + m.malLen * s + 25, yTop + 4);
            ctx.fillText(Math.round(m.malLen) + ' mm', x0 + (m.malLen * s) / 2 - 25, ground + 22);
            ctx.font = 'bold 14px sans-serif';
            ctx.fillText(m.totalPieces + ' peças · ' + m.layers + ' camadas', x0, 22);
        }

        let viewMode = '3d';

        function shade(hex, f) {
            const n = parseInt(hex.slice(1), 16);
            const r = Math.min(255, Math.round(((n >> 16) & 255) * f));
            const g = Math.min(255, Math.round(((n >> 8) & 255) * f));
            const b = Math.min(255, Math.round((n & 255) * f));
            return 'rgb(' + r + ',' + g + ',' + b + ')';
        }

        function drawMalote3D(c, m) {
            const ang = 35 * Math.PI / 180, K = 0.5;          // inclinação e redução da profundidade
            const kx = K * Math.cos(ang), ky = K * Math.sin(ang);
            const D = c.depth;
            const marginL = 40, marginR = 120, marginT = 50, marginB = 40;
            const s = Math.min(520 / (c.maxH + D * ky), 900 / (m.malLen + D * kx));

            canvas.width = Math.ceil((m.malLen + D * kx) * s + marginL + marginR);
            canvas.height = Math.ceil((c.maxH + D * ky) * s + marginT + marginB);
            ctx.clearRect(0, 0, canvas.width, canvas.height);

            const x0 = marginL;
            const ground = canvas.height - marginB;

            // x = comprimento, y = profundidade, z = altura (mm) -> ecrã
            const P = function(x, y, z) {
                return [x0 + (x + y * kx) * s, ground - (z + y * ky) * s];
            };
            function poly(pts, fill) {
                ctx.beginPath();
                pts.forEach(function(p, i) { if (i) ctx.lineTo(p[0], p[1]); else ctx.moveTo(p[0], p[1]); });
                ctx.closePath();
                ctx.fillStyle = fill; ctx.fill();
                ctx.strokeStyle = 'rgba(0,0,0,0.35)'; ctx.lineWidth = 1; ctx.stroke();
            }
            function line(a, b) {
                ctx.beginPath(); ctx.moveTo(a[0], a[1]); ctx.lineTo(b[0], b[1]);
                ctx.strokeStyle = COLORS.pieceLine; ctx.lineWidth = 1; ctx.stroke();
            }

            // Paralelepípedo: x, z = canto inferior frontal esquerdo; w, h, d = comprimento, altura, profundidade
            function box(x, z, w, h, d, color, det) {
                poly([P(x + w, 0, z), P(x + w, d, z), P(x + w, d, z + h), P(x + w, 0, z + h)], shade(color, 0.75)); // lado
                poly([P(x, 0, z + h), P(x + w, 0, z + h), P(x + w, d, z + h), P(x, d, z + h)], shade(color, 1.25)); // topo
                poly([P(x, 0, z), P(x + w, 0, z), P(x + w, 0, z + h), P(x, 0, z + h)], color);                      // frente

                if (!det) return;
                // peças empilhadas (frente e lado)
                for (let k = 1; k < det.stack; k++) {
                    const zz = z + k * det.T;
                    line(P(x, 0, zz), P(x + w, 0, zz));
                    line(P(x + w, 0, zz), P(x + w, d, zz));
                }
                // peças ao longo da profundidade (topo e lado)
                for (let y = det.W; y < d - 0.5; y += det.W) {
                    line(P(x, y, z + h), P(x + w, y, z + h));
                    line(P(x + w, y, z), P(x + w, y, z + h));
                }
                // junção das duas peças (triplo)
                if (det.junction) {
                    line(P(det.junction, 0, z), P(det.junction, 0, z + h));
                    line(P(det.junction, 0, z + h), P(det.junction, d, z + h));
                }
            }

            const tw = c.trav.W;
            let z = 0;

            // Base
            m.basePositions.forEach(function(p) {
                box(p - tw / 2, 0, tw, c.baseH, D, COLORS.base, null);
            });
            z += c.baseH;

            // Camadas + travamentos (de baixo para cima)
            const det = { stack: c.stackN, T: c.part.T, W: c.part.W, junction: m.along > 1 ? c.part.L : 0 };
            for (let i = 0; i < m.layers; i++) {
                box(0, z, m.malLen, m.layerH, m.layerDepth, COLORS.piece, det);
                z += m.layerH;
                if (i < m.layers - 1) {
                    m.positions.forEach(function(p) {
                        box(p - tw / 2, z, tw, m.stH, D, COLORS.trav, null);
                    });
                    z += m.stH;
                }
            }

            // Altura máxima (linha tracejada na frente e no lado)
            ctx.setLineDash([6, 4]);
            ctx.strokeStyle = '#000000';
            ctx.lineWidth = 1.5;
            ctx.beginPath();
            let a = P(0, 0, m.height), b = P(m.malLen, 0, m.height), d2 = P(m.malLen, D, m.height);
            ctx.moveTo(a[0], a[1]); ctx.lineTo(b[0], b[1]); ctx.lineTo(d2[0], d2[1]);
            ctx.stroke();
            ctx.setLineDash([]);

            // Textos
            ctx.font = '13px sans-serif';
            ctx.fillStyle = '#000000';
            const top = P(m.malLen, 0, m.height);
            ctx.fillText(Math.round(m.height) + ' mm', d2[0] + 8, d2[1] + 4);
            const bl = P(m.malLen / 2, 0, 0);
            ctx.fillText(Math.round(m.malLen) + ' mm', bl[0] - 25, bl[1] + 20);
            ctx.font = 'bold 14px sans-serif';
            ctx.fillText(m.totalPieces + ' peças · ' + m.layers + ' camadas', x0, 24);
        }

        function update() {
            const c = getConfig();
            const err = validate(c);
            if (err) {
                $('#calculationResults').html('<p>' + err + '</p>');
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                return;
            }

            const m = computeMalote(c);
            const notasHT = c.ht.notes.map(function(n) {
                return '<div class="alert alert-info py-1 mb-2">' + n + '</div>';
            }).join('');
            if (m.layers < 1) {
                $('#calculationResults').html('<div class="alert alert-danger mb-0">Com estas medidas não cabe nenhuma camada na altura máxima de ' + c.maxH + ' mm.</div>');
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                return;
            }

            // Volumes (m³)
            const volPecas = (m.totalPieces * c.part.L * c.part.W * c.part.T) / 1e9;
            // No malote simples os travamentos e a base já estão contados nas peças
            const volTrav = m.isSimples ? 0 : (
                (m.totalTravs * c.trav.L * c.trav.W * c.trav.T) +
                (m.baseTravs * c.trav.L * c.trav.W * c.baseH)
            ) / 1e9;
            const volTotal = volPecas + volTrav;
            const pesoEstimado = volTotal * 700; // 700 kg/m³ (valor de exemplo) 616 kg/m³ (Madeira muito seca)

            let resultadosHtml;
            if (m.isSimples) {
                resultadosHtml = `
                    <p><strong>Total de peças:</strong> ${m.totalPieces}</p>
                    <p><strong>Peças por travamento:</strong> ${m.perTrav}</p>
                    <p><strong>Peças na base:</strong> ${m.perBase}</p>
                    <p><strong>Camadas:</strong> ${m.layers} (de ${c.stackN} peças cada)</p>
                    <p><strong>Altura final:</strong> ${Math.round(m.height)} mm</p>
                    <p><strong>Volume total:</strong> ${volTotal.toFixed(4)} m³</p>
                    <p><strong>Peso estimado:</strong> ${pesoEstimado.toFixed(2)} kg</p>`;
            } else {
                const pecasPorTrav = c.trav.nP;
                const pecasPorBase = Math.max(1, Math.round(c.baseH / c.trav.unitT));
                const pecasTravs = m.totalTravs * pecasPorTrav;
                const pecasBases = m.baseTravs * pecasPorBase;
                resultadosHtml = `
                    <p><strong>Total de peças:</strong> ${m.totalPieces}</p>
                    <p><strong>Total de peças nos travamentos:</strong> ${pecasTravs + pecasBases}</p>
                    <p><strong>Peças por travamento:</strong> ${pecasPorTrav}</p>
                    <p><strong>Peças na base:</strong> ${pecasPorBase}</p>
                    <p><strong>Camadas:</strong> ${m.layers} (de ${c.stackN} peças cada)</p>
                    <p><strong>Altura final:</strong> ${Math.round(m.height)} mm</p>
                    <p><strong>Volume total peças:</strong> ${volPecas.toFixed(4)} m³</p>
                    <p><strong>Volume total travamentos:</strong> ${volTrav.toFixed(4)} m³</p>
                    <p><strong>Volume total:</strong> ${volTotal.toFixed(4)} m³</p>
                    <p><strong>Peso estimado:</strong> ${pesoEstimado.toFixed(2)} kg</p>`;
            }

            $('#calculationResults').html(notasHT + resultadosHtml);

            if (viewMode === '3d') drawMalote3D(c, m); else drawMalote(c, m);
        }

        $('.view-btn').on('click', function() {
            viewMode = $(this).data('view');
            $('.view-btn').removeClass('active');
            $(this).addClass('active');
            update();
        });

        $('#maloteType').change(function() { adjustLayout(); update(); });
        $('.calc-field').on('input', update);

        adjustLayout();
        update();
    });
    </script>
</body>
</html>