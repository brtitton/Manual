<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/ServerCheck.php';

security_start_session();
security_require_server_check_json();

try {
    security_json(ServerCheck::run());
} catch (Throwable $e) {
    error_log('Erro no check do servidor: ' . $e->getMessage());
    security_json(array(
        'success' => false,
        'message' => 'Erro ao executar check do servidor.'
    ), 500);
}
