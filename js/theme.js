// Alternância entre tema claro e escuro.
// O estado fica em localStorage ("theme": "dark" | "light") e é aplicado cedo
// pelo header.php (antes de desenhar a página) para não haver "flash" branco.
document.addEventListener("DOMContentLoaded", function () {
    var botao = document.getElementById("theme-toggle");
    if (!botao) return;
    var raiz = document.documentElement;

    function atualizarBotao() {
        var escuro = raiz.getAttribute("data-bs-theme") === "dark";
        botao.innerHTML = escuro ? '<i class="bi bi-sun"></i>' : '<i class="bi bi-moon"></i>';
        botao.title = escuro ? "Mudar para tema claro" : "Mudar para tema escuro";
    }

    botao.addEventListener("click", function () {
        var escuro = raiz.getAttribute("data-bs-theme") === "dark";
        if (escuro) {
            raiz.removeAttribute("data-bs-theme");
        } else {
            raiz.setAttribute("data-bs-theme", "dark");
        }
        try { localStorage.setItem("theme", escuro ? "light" : "dark"); } catch (e) {}
        atualizarBotao();
    });

    // mantém várias separadores/janelas abertos em sintonia
    window.addEventListener("storage", function (e) {
        if (e.key !== "theme") return;
        if (e.newValue === "dark") raiz.setAttribute("data-bs-theme", "dark");
        else raiz.removeAttribute("data-bs-theme");
        atualizarBotao();
    });

    atualizarBotao();
});
