<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/_boleto_link.php';
require_once __DIR__ . '/../../config/database.php';

$token = $_GET['token'] ?? '';
$info = confirmacao_verificar_token($token);

if (!$info) {
    http_response_code(400);
    exit('Link inválido ou expirado.');
}

$db = new Database();
$conn = $db->getConnection();
if (!$conn) {
    http_response_code(500);
    exit('Erro interno.');
}

$stmt = $conn->prepare("UPDATE correios_registros SET confirmado_em = NOW() WHERE id = ?");
$stmt->execute([$info['id']]);

exit('Recebimento confirmado. Obrigado!');
