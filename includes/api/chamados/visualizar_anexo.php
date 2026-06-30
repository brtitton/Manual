<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/ConfidentialTickets.php';

security_start_session();

if (!security_is_logged_in()) {
    http_response_code(401);
    exit('Não autorizado');
}

$path = (string)($_GET['path'] ?? '');
$path = str_replace('\\', '/', trim($path));
$path = ltrim($path, '/');

if ($path === '' || strpos($path, '..') !== false || strpos($path, 'uploads/chamados/') !== 0) {
    http_response_code(400);
    exit('Anexo inválido');
}

try {
    $db = new Database();
    $conn = $db->getConnection();
    ConfidentialTickets::ensureSchema($conn);

    $stmt = $conn->prepare("
        SELECT id AS chamado_id
        FROM chamados
        WHERE anexo = :path_chamado
        UNION
        SELECT chamado_id
        FROM atualizacoes_chamado
        WHERE anexo = :path_atualizacao
        LIMIT 1
    ");
    $stmt->execute([
        ':path_chamado' => $path,
        ':path_atualizacao' => $path,
    ]);

    $chamadoId = (int)$stmt->fetchColumn();
    if ($chamadoId <= 0 || !security_user_can_access_ticket($conn, $chamadoId)) {
        http_response_code(403);
        exit('Acesso negado');
    }

    $stmtTicket = $conn->prepare("SELECT id, usuario_id, is_confidential FROM chamados WHERE id = ? LIMIT 1");
    $stmtTicket->execute([$chamadoId]);
    $ticket = $stmtTicket->fetch(PDO::FETCH_ASSOC);
    if (!$ticket || !ConfidentialTickets::currentUserCanViewTicket($conn, $ticket)) {
        http_response_code(403);
        exit('Acesso negado');
    }

    // 3 níveis acima: chamados/ → api/ → includes/ → projeto root
    $base = realpath(__DIR__ . '/../../../uploads/chamados');
    $file = realpath(__DIR__ . '/../../../' . $path);

    if (!$base || !$file || strpos($file, $base) !== 0 || !is_file($file)) {
        http_response_code(404);
        exit('Arquivo não encontrado');
    }

    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $mimeMap = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'bmp' => 'image/bmp',
        'webp' => 'image/webp',
    ];
    $mime = $mimeMap[$ext] ?? 'application/octet-stream';
    $name = basename($file);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: inline; filename="' . str_replace(['"', "\r", "\n"], '', $name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=300');
    readfile($file);
    exit;
} catch (Throwable $e) {
    error_log('Erro ao visualizar anexo: ' . $e->getMessage());
    http_response_code(500);
    exit('Erro ao visualizar anexo');
}
