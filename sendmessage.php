<?php
require 'vendor/autoload.php';
require_once "config.php";
require_once "whatsapp.php";
checkAuth();

if (enviarMensagemWhatsApp('Envio de mensagens a funcionar')) {
    echo "Enviado.";
} else {
    echo "Erro ao enviar mensagem (ver error_log para detalhes).";
}