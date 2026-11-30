<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

// ==========================
// INPUTS
// ==========================
$diametro = $_POST['diametro'] ?? 300;
$r = $diametro / 2;

$lp = $_POST['lp'] ?? 150;
$ep = $_POST['ep'] ?? 20;

$ls = $_POST['ls'] ?? 100;
$es = $_POST['es'] ?? 20;

$kerf = $_POST['kerf'] ?? 3;

// novo parâmetro 👇
$modo = $_POST['modo'] ?? 'normal';

// ==========================
// FUNÇÕES
// ==========================

function larguraDisponivel($r, $y) {
    $val = $r*$r - $y*$y;
    if ($val <= 0) return 0;
    return 2 * sqrt($val);
}

// valida se a tábua está 100% dentro do círculo
function cabeNoTronco($r, $x, $y, $w, $h) {

    $pontos = [
        [$x, $y],
        [$x + $w, $y],
        [$x, $y + $h],
        [$x + $w, $y + $h]
    ];

    foreach ($pontos as $p) {
        if (($p[0]*$p[0] + $p[1]*$p[1]) > ($r*$r)) {
            return false;
        }
    }

    return true;
}

// ==========================
// SIMULAÇÃO
// ==========================
function simular($diametro, $lp, $ep, $ls, $es, $kerf, $linhasCant, $modo) {

    $r = $diametro / 2;

    $tabuas = [];
    $area = 0;
    $num = 0;

    // ===== CANT =====
    $cant_altura = $linhasCant * $ep + ($linhasCant - 1) * $kerf;

    if ($cant_altura > $diametro) {
        return ["aproveitamento" => 0, "tabuas" => [], "num" => 0];
    }

    $topo_cant = $cant_altura / 2;
    $base_cant = -$cant_altura / 2;

    // ==========================
    // 1. PRINCIPAIS
    // ==========================
    $y = $base_cant;

    for ($i = 0; $i < $linhasCant; $i++) {

        $centroY = $y + ($ep / 2);

        if (abs($centroY) + ($ep/2) <= $r) {

            $largura = larguraDisponivel($r, $centroY);

            $x = -($lp/2);

            $ok = ($modo == 'normal') || cabeNoTronco($r, $x, $y, $lp, $ep);

            if ($largura >= $lp && $ok) {

                $tabuas[] = [
                    "x" => $x,
                    "y" => $y,
                    "largura" => $lp,
                    "altura" => $ep,
                    "tipo" => "P"
                ];

                $area += $lp * $ep;
                $num++;
            }
        }

        $y += $ep + $kerf;
    }

    // ==========================
    // 2. TOPO
    // ==========================
    $y = $topo_cant + $kerf;

    if ($y + $es <= $r) {

        $centroY = $y + ($es/2);

        if (abs($centroY) + ($es/2) <= $r) {

            $largura = larguraDisponivel($r, $centroY);

            $x = -($ls/2);

            $ok = ($modo == 'normal') || cabeNoTronco($r, $x, $y, $ls, $es);

            if ($largura >= $ls && $ok) {

                $tabuas[] = [
                    "x" => $x,
                    "y" => $y,
                    "largura" => $ls,
                    "altura" => $es,
                    "tipo" => "S"
                ];

                $area += $ls * $es;
                $num++;
            }
        }
    }

    // ==========================
    // 3. BASE
    // ==========================
    $y = $base_cant - $es - $kerf;

    if ($y >= -$r) {

        $centroY = $y + ($es/2);

        if (abs($centroY) + ($es/2) <= $r) {

            $largura = larguraDisponivel($r, $centroY);

            $x = -($ls/2);

            $ok = ($modo == 'normal') || cabeNoTronco($r, $x, $y, $ls, $es);

            if ($largura >= $ls && $ok) {

                $tabuas[] = [
                    "x" => $x,
                    "y" => $y,
                    "largura" => $ls,
                    "altura" => $es,
                    "tipo" => "S"
                ];

                $area += $ls * $es;
                $num++;
            }
        }
    }

    $area_tronco = pi() * $r * $r;

    return [
        "tabuas" => $tabuas,
        "num" => $num,
        "aproveitamento" => ($area / $area_tronco) * 100
    ];
}

// ==========================
// OTIMIZAÇÃO
// ==========================
function otimizar($diametro, $lp, $ep, $ls, $es, $kerf, $modo) {

    $melhor = null;
    $melhorAproveitamento = 0;

    $maxLinhas = floor($diametro / ($ep + $kerf));

    for ($linhas = 1; $linhas <= $maxLinhas; $linhas++) {

        $res = simular($diametro, $lp, $ep, $ls, $es, $kerf, $linhas, $modo);

        if ($res['aproveitamento'] > $melhorAproveitamento) {
            $melhorAproveitamento = $res['aproveitamento'];
            $melhor = $res;
            $melhor['linhas_cant'] = $linhas;
        }
    }

    if ($melhor === null) {
        return [
            "tabuas" => [],
            "num" => 0,
            "aproveitamento" => 0,
            "linhas_cant" => 0
        ];
    }

    return $melhor;
}

// ==========================
// EXECUÇÃO
// ==========================
$resultado = otimizar($diametro, $lp, $ep, $ls, $es, $kerf, $modo);

echo json_encode([
    "diametro" => $diametro,
    "tabuas" => $resultado['tabuas'],
    "num_tabuas" => $resultado['num'],
    "aproveitamento" => $resultado['aproveitamento'],
    "desperdicio" => 100 - $resultado['aproveitamento'],
    "linhas_cant" => $resultado['linhas_cant'],
    "modo" => $modo
]);

exit;
?>