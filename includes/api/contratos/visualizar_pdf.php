<?php
/**
 * visualizar_pdf.php — Abre o PDF/DOCX vinculado a um contrato para o admin
 * visualizar inline, sem depender do link público de WhatsApp (que tem
 * validade própria e pode estar expirado). Requer login + admin.
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) { http_response_code(403); exit('Acesso negado.'); }

$arquivo = basename(trim((string)($_GET['arquivo'] ?? '')));
if ($arquivo === '') { http_response_code(400); exit('Arquivo não informado.'); }

$baseDir = realpath(__DIR__ . '/../../docs/contratos_anexos/');
$absPath = $baseDir ? realpath($baseDir . DIRECTORY_SEPARATOR . $arquivo) : false;

if ($absPath === false || strpos($absPath, $baseDir) !== 0 || !is_file($absPath)) {
    http_response_code(404);
    exit('Arquivo não encontrado.');
}

$ext  = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
$mime = match ($ext) {
    'pdf'  => 'application/pdf',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'doc'  => 'application/msword',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'xls'  => 'application/vnd.ms-excel',
    'txt'  => 'text/plain',
    default => 'application/octet-stream',
};

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . rawurlencode($arquivo) . '"');
header('Content-Length: ' . filesize($absPath));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');

readfile($absPath);
exit;
