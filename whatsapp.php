<?php
// Função reutilizável para enviar mensagens WhatsApp via OpenWA.
// Pressupõe que vendor/autoload.php e config.php (com as constantes OPENWA_*)
// já foram incluídos pelo script que chama esta função.

use OpenWA\Client;
use OpenWA\Exceptions\OpenWAConflictException;
use OpenWA\Exceptions\OpenWAApiException;

function enviarMensagemWhatsApp($texto, $chatId = null) {
    static $client = null;

    if ($client === null) {
        $client = new Client([
            'baseUrl' => OPENWA_BASE_URL,
            'apiKey'  => OPENWA_API_KEY,
        ]);
    }

    $destino = $chatId ?? OPENWA_CHATID;

    try {
        $client->messages->sendText(OPENWA_SESSION_ID, [
            'chatId' => $destino,
            'text'   => $texto,
        ]);
        return true;

    } catch (OpenWAConflictException $e) {
        // 409 — sessão do WhatsApp não está pronta
        error_log("OpenWA: sessão não pronta — " . $e->getMessage());
        return false;

    } catch (OpenWAApiException $e) {
        // 404, 403, etc.
        error_log("OpenWA API erro: " . $e->getMessage());
        return false;

    } catch (\Exception $e) {
        error_log("OpenWA erro inesperado: " . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------------------
// Tipos de contacto (tblcontactos.Tipo)
//
//   grupo    -> mensagens por CARGA (com referência da carga e cliente).
//               Escolhe-se em gerir_contactos.php quais recebe:
//               MsgATerminar (faltam 5 malotes da carga) e MsgTerminou (carga terminou).
//
//   operador -> mensagens por MEDIDA (sem cliente), para quem abastece a linha:
//               faltam 5 malotes da medida, faltam 2 e a medida terminou.
//               Recebe apenas das linhas associadas em tblcontactoslinhas
//               (ContactoID, LinhaID); a fábrica decorre da linha (tbllinha.fabrica).
// ---------------------------------------------------------------------------

// Mapa dos "tipos" de mensagem de GRUPO para as colunas reais da tblcontactos.
// Mantém-se centralizado aqui para a página de gestão e o envio de mensagens usarem sempre as mesmas chaves.
const TIPOS_MENSAGEM = [
    'a_terminar' => 'MsgATerminar',  // faltam 5 malotes para terminar a carga
    'terminou'   => 'MsgTerminou',   // a carga terminou
];

// Devolve os chatIds dos GRUPOS ativos subscritos a um ou mais tipos de mensagem.
// $tipos pode ser uma string ('a_terminar') ou um array (['a_terminar', 'terminou']) — union, sem duplicados.
function getContactosPorTipo($link, $tipos) {
    $tipos = (array) $tipos;
    $colunas = [];
    foreach ($tipos as $tipo) {
        if (isset(TIPOS_MENSAGEM[$tipo])) {
            $colunas[] = TIPOS_MENSAGEM[$tipo];
        }
    }
    if (empty($colunas)) return [];

    $condicao = implode(' = 1 OR ', $colunas) . ' = 1';
    $sql = "SELECT DISTINCT ChatId FROM tblcontactos WHERE Ativo = 1 AND Tipo = 'grupo' AND ({$condicao})";
    $resultado = $link->query($sql);

    $chatIds = [];
    while ($row = $resultado->fetch_assoc()) {
        $chatIds[] = $row['ChatId'];
    }
    return $chatIds;
}

// Envia $texto a todos os GRUPOS ativos subscritos a $tipos (ver getContactosPorTipo).
// Nunca deixa uma falha do WhatsApp/BD interromper quem chama (ex.: a importação de malotes).
function enviarMensagemParaTipo($link, $tipos, $texto) {
    try {
        foreach (getContactosPorTipo($link, $tipos) as $chatId) {
            enviarMensagemWhatsApp($texto, $chatId);
        }
    } catch (\Throwable $e) {
        error_log("WhatsApp (grupos): " . $e->getMessage());
    }
}

// Devolve os chatIds dos OPERADORES ativos que recebem mensagens da linha $linhaId.
function getOperadoresPorLinha($link, $linhaId) {
    $sql = "SELECT DISTINCT c.ChatId
            FROM tblcontactos c
            JOIN tblcontactoslinhas cl ON cl.ContactoID = c.ContactoID
            WHERE c.Ativo = 1 AND c.Tipo = 'operador' AND cl.LinhaID = ?";
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $linhaId);
    $stmt->execute();
    $resultado = $stmt->get_result();

    $chatIds = [];
    while ($row = $resultado->fetch_assoc()) {
        $chatIds[] = $row['ChatId'];
    }
    $stmt->close();
    return $chatIds;
}

// Nome da linha e da fábrica (ex.: ['linha' => 'Linha 1', 'fabrica' => 'Fábrica 1']).
// Se a fábrica não puder ser obtida, devolve só a linha.
function getInfoLinha($link, $linhaId) {
    $info = ['linha' => "Linha {$linhaId}", 'fabrica' => ''];
    try {
        $sql = "SELECT l.linha, s.site AS fabrica
                FROM tbllinha l
                LEFT JOIN tblsites s ON s.siteID = l.fabrica
                WHERE l.linhaID = ?";
        $stmt = $link->prepare($sql);
        $stmt->bind_param("i", $linhaId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            if (!empty($row['linha']))   $info['linha']   = $row['linha'];
            if (!empty($row['fabrica'])) $info['fabrica'] = $row['fabrica'];
        }
    } catch (\Throwable $e) {
        error_log("WhatsApp (info da linha): " . $e->getMessage());
    }
    return $info;
}

// Envia aos OPERADORES da linha $linhaId o aviso de uma MEDIDA:
//   $faltam > 0  -> "faltam N malotes da medida X"  (chamado com 5 e com 2)
//   $faltam == 0 -> "terminou a medida X"
// Sem referência de carga nem cliente: quem abastece só precisa de saber a medida.
function enviarMensagemOperadoresMedida($link, $linhaId, $medida, $faltam) {
    try {
        $chatIds = getOperadoresPorLinha($link, $linhaId);
        if (empty($chatIds)) return;

        $info = getInfoLinha($link, $linhaId);
        $onde = $info['fabrica'] !== '' ? "{$info['linha']} ({$info['fabrica']})" : $info['linha'];

        if ($faltam > 0) {
            $texto = "{$onde}: faltam {$faltam} malotes da medida {$medida}.";
        } else {
            $texto = "{$onde}: terminou a medida {$medida}.";
        }

        foreach ($chatIds as $chatId) {
            enviarMensagemWhatsApp($texto, $chatId);
        }
    } catch (\Throwable $e) {
        error_log("WhatsApp (operadores): " . $e->getMessage());
    }
}
