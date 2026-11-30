<?php
$api_key = bin2hex(random_bytes(32)); // Generate a secure API key
echo $api_key;
$pdo = new PDO('mysql:host=localhost;dbname=producao', 'smlamelas', 'Sml500245843*');
$pdo->prepare("INSERT INTO api_keys (key_value) VALUES (?)")->execute([$api_key]);
?>