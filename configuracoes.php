<?php
/**
 * configuracoes.php — APOSENTADO.
 * As configurações foram migradas para o Painel de Administração →
 * "Configurações do Sistema" (accordions). Este stub apenas redireciona
 * para não quebrar bookmarks/links antigos.
 */
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');

require_once __DIR__ . '/includes/classes/Permissions.php';

$userNivel = $_SESSION['user_level'] ?? 'usuario';

if (Permissions::isAdminLevel($userNivel)) {
    header('Location: admin.php#configuracoesSistema');
} else {
    header('Location: home.php');
}
exit;
