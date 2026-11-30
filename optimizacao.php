<?php
// Initialize the session
require_once "config.php";
checkAuth();

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Otimização de Madeira</title>
    <?php include 'header.php'; ?>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .container { display: flex; gap: 30px; flex-wrap: wrap; }
        .form-area { background: var(--superficie-2); padding: 20px; border-radius: 8px; flex: 1; min-width: 300px; }
        .canvas-area { flex: 1; min-width: 400px; text-align: center; }
        .form-group { margin-bottom: 10px; }
        .form-group label { display: inline-block; width: 180px; }
        input { padding: 5px; width: 100px; }
        button { padding: 10px 20px; margin-top: 10px; background: #4CAF50; color: white; border: none; cursor: pointer; }
        button:hover { background: #45a049; }
        button:disabled { background: #ccc; cursor: not-allowed; }
        .result { margin-top: 20px; padding: 15px; background: #e0e0e0; border-radius: 8px; text-align: left; }
        canvas { background: var(--fundo); border: 1px solid #000; }
        .loading { text-align: center; padding: 20px; color: var(--texto-suave); }
        .error { color: red; }
        .legenda { margin-top: 10px; font-size: 12px; }
        .legenda span { display: inline-block; width: 20px; height: 20px; margin-right: 5px; }
        .legenda .principal { background: #FFD700; border: 1px solid #000; }
        .legenda .secundaria { background: #FFA500; border: 1px solid #000; }
        .button-group { margin-top: 15px; display: flex; gap: 10px; }
        .btn-pdf { background: #f44336; }
        .btn-pdf:hover { background: #da190b; }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>
    <h1>Otimização de Corte de Madeira</h1>
    <div class="container">
        <div class="form-area">
            <form id="form">
                <div class="form-group">
                    <label>Modo:</label>
                    <select name="modo" id="modo">
                        <option value="strict">Quina Viva</option>
                        <option value="normal">Aproveitamento Máximo</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Diâmetro (mm):</label>
                    <input type="number" name="diametro" id="diametro" value="200" step="1" required>
                </div>
                <div class="form-group">
                    <label>Largura principal (mm):</label>
                    <input type="number" name="lp" id="lp" value="150" step="1" required>
                </div>
                <div class="form-group">
                    <label>Espessura principal (mm):</label>
                    <input type="number" name="ep" id="ep" value="20" step="1" required>
                </div>
                <div class="form-group">
                    <label>Largura secundária (mm):</label>
                    <input type="number" name="ls" id="ls" value="100" step="1" required>
                </div>
                <div class="form-group">
                    <label>Espessura secundária (mm):</label>
                    <input type="number" name="es" id="es" value="20" step="1" required>
                </div>
                <div class="form-group">
                    <label>Espessura do Corte (mm):</label>
                    <input type="number" name="kerf" id="kerf" value="3.5" step="0.5" required>
                </div>
                <button type="submit">Calcular</button>
            </form>
        </div>
        <div class="canvas-area">
            <canvas id="canvas" width="400" height="400"></canvas>
            <div class="legenda">
                <span class="principal"></span> Tábuas Principais
                <span class="secundaria" style="margin-left: 10px;"></span> Tábuas Secundárias
            </div>
            <div id="resultado" class="result"></div>
            <div class="button-group">
                <button id="btnPdf" class="btn-pdf" style="display:none;">📄 Gerar Relatório PDF</button>
            </div>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script>
        const canvas = document.getElementById("canvas");
        const ctx = canvas.getContext("2d");
        const resultDiv = document.getElementById("resultado");
        const submitBtn = document.querySelector("button[type='submit']");
        const btnPdf = document.getElementById("btnPdf");
        
        let currentData = null;
        
        function calcular() {
            submitBtn.disabled = true;
            submitBtn.textContent = "Calculando...";
            resultDiv.innerHTML = '<div class="loading">Calculando melhor configuração...</div>';
            btnPdf.style.display = "none";

            const formData = new FormData(document.getElementById("form"));

            fetch("calcular.php", { method: "POST", body: formData })
                .then(res => {
                    if (!res.ok) throw new Error(`HTTP error! status: ${res.status}`);
                    return res.json();
                })
                .then(data => {
                    currentData = data;
                    const lp = parseFloat(document.getElementById("lp").value);
                    const ep = parseFloat(document.getElementById("ep").value);
                    const ls = parseFloat(document.getElementById("ls").value);
                    const es = parseFloat(document.getElementById("es").value);
                    desenhar(data, lp, ep, ls, es);
                    mostrarResultados(data, lp, ep, ls, es);
                    btnPdf.style.display = "inline-block";
                })
                .catch(err => {
                    console.error("Erro:", err);
                    resultDiv.innerHTML = `<span class="error">Erro ao calcular: ${err.message}</span>`;
                    ctx.clearRect(0, 0, 400, 400);
                    btnPdf.style.display = "none";
                })
                .finally(() => {
                    submitBtn.disabled = false;
                    submitBtn.textContent = "Calcular";
                });
        }

        document.getElementById("form").addEventListener("submit", function(e) {
            e.preventDefault();
            calcular();
        });

        // cálculo inicial, sem simular submit
        setTimeout(calcular, 100);
        
        function desenhar(data, lp, ep, ls, es) {
            ctx.clearRect(0, 0, 400, 400);
            
            if (!data.tabuas || data.tabuas.length === 0) {
                ctx.font = "14px Arial";
                ctx.fillStyle = "#666";
                ctx.fillText("Nenhuma tábua possível", 140, 200);
                return;
            }
            
            // Calcular escala
            const drawSize = 360;
            const scale = drawSize / data.diametro;
            const cx = 200;
            const cy = 200;
            const r = (data.diametro / 2) * scale;
            
            // Desenha o tronco
            ctx.beginPath();
            ctx.arc(cx, cy, r, 0, Math.PI * 2);
            ctx.fillStyle = "#DEB887";
            ctx.fill();
            ctx.strokeStyle = "#8B4513";
            ctx.lineWidth = 2;
            ctx.stroke();
            
            // Desenha as tábuas
            data.tabuas.forEach(t => {
                ctx.fillStyle = (t.tipo === "P") ? "#FFD700" : "#FFA500";
                const x = cx + (t.x * scale);
                const y = cy + (t.y * scale);
                const w = t.largura * scale;
                const h = t.altura * scale;
                
                ctx.fillRect(x, y, w, h);
                ctx.strokeStyle = "#000";
                ctx.lineWidth = 1;
                ctx.strokeRect(x, y, w, h);
                
                // Adicionar texto com as medidas
                ctx.font = "bold 10px Arial";
                ctx.fillStyle = "#000";
                ctx.textAlign = "center";
                ctx.textBaseline = "middle";
                
                const text = `${t.largura}×${t.altura}`;
                const textX = x + (w / 2);
                const textY = y + (h / 2);
                
                // Verificar se o texto cabe dentro da tábua
                ctx.fillStyle = "#000";
                if (w > 30 && h > 15) {
                    ctx.fillText(text, textX, textY);
                } else if (w > 20) {
                    ctx.font = "8px Arial";
                    ctx.fillText(text, textX, textY);
                }
            });
        }
        
        function mostrarResultados(data, lp, ep, ls, es) {
            let html = '<strong>📊 Resultados da Otimização:</strong><br><br>';
            const principais = data.tabuas.filter(t => t.tipo === "P").length;
            const secundarias = data.tabuas.filter(t => t.tipo === "S").length;
            html += `📐 Diâmetro do tronco: ${data.diametro} mm<br>`;
            html += `🪵 Total de tábuas: ${data.num_tabuas}<br>`;
            html += `   • Tábuas principais (${lp}×${ep}mm): ${principais}<br>`;
            html += `   • Tábuas secundárias (${ls}×${es}mm): ${secundarias}<br>`;
            html += `📈 Aproveitamento: ${data.aproveitamento.toFixed(2)}%<br>`;
            html += `🗑️ Desperdício: ${data.desperdicio.toFixed(2)}%<br>`;

            resultDiv.innerHTML = html;
        }
        
        // Gerar PDF
        btnPdf.addEventListener("click", async function() {
    if (!currentData) return;
    
    btnPdf.disabled = true;
    btnPdf.textContent = "Gerando PDF...";
    
    try {
        // Get canvas image as base64
        const canvasImage = canvas.toDataURL('image/png');
        
        // Create form data for PDF generation
        const formData = new FormData();
        formData.append('diametro', document.getElementById("diametro").value);
        formData.append('lp', document.getElementById("lp").value);
        formData.append('ep', document.getElementById("ep").value);
        formData.append('ls', document.getElementById("ls").value);
        formData.append('es', document.getElementById("es").value);
        formData.append('kerf', document.getElementById("kerf").value);
        formData.append('num_tabuas', currentData.num_tabuas);
        formData.append('aproveitamento', currentData.aproveitamento);
        formData.append('desperdicio', currentData.desperdicio);
        formData.append('linhas_cant', currentData.linhas_cant);
        formData.append('tabuas', JSON.stringify(currentData.tabuas));
        formData.append('canvas_image', canvasImage);
        
        // Submit to PDF generator
        const response = await fetch('report_optimizacao.php', {
            method: 'POST',
            body: formData
        });
        
        if (!response.ok) {
            throw new Error('Erro ao gerar PDF');
        }
        
        // Get the PDF blob
        const blob = await response.blob();
        
        // Create download link
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `relatorio_optimizacao_${Date.now()}.pdf`;
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        a.remove();
        
    } catch (error) {
        console.error('Erro ao gerar PDF:', error);
        alert('Erro ao gerar PDF: ' + error.message);
    } finally {
        btnPdf.disabled = false;
        btnPdf.textContent = "📄 Gerar Relatório PDF";
    }
});
        
        // Trigger initial calculation
        setTimeout(() => {
            document.getElementById("form").dispatchEvent(new Event("submit"));
        }, 100);
    </script>
</body>
</html>