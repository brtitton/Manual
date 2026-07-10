<?php
/**
 * listar_cpfs_grid.php — lista leve (sem paginação) de todos os registros do
 * grid que têm CPF preenchido, para o matching client-side de "Importar
 * Boletos" (o navegador compara contra os arquivos da pasta escolhida sem
 * precisar ir e voltar ao servidor por página).
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Acesso negado.']));
}

$db   = new Database();
$conn = $db->getConnection();
if (!$conn) {
    exit(json_encode(['success' => false, 'message' => 'Falha na conexão.']));
}

$stmt = $conn->query(
    "SELECT id, cpf, numero_contrato, nome_titular, arquivo_pdf, retido_ate
     FROM whatsapp_contratos
     WHERE cpf IS NOT NULL AND cpf != ''"
);
$registros = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode([
    'success'   => true,
    'total'     => count($registros),
    'registros' => $registros,
], JSON_UNESCAPED_UNICODE);
