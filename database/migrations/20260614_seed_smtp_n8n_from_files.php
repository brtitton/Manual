<?php
/**
 * Migração: semeia app_settings (grupos smtp/n8n) a partir dos arquivos de
 * configuração existentes (email_config.php, n8n_config.php).
 *
 * - NÃO contém segredos: lê os valores dos arquivos em tempo de execução.
 * - Idempotente: só grava uma key se ela ainda não existir / estiver vazia no banco.
 * - Após rodar, o banco passa a ser a fonte; os arquivos viram fallback.
 *
 * Uso (dev e produção):
 *   php database/migrations/20260614_seed_smtp_n8n_from_files.php
 *
 * Em produção: rode UMA vez, confirme o envio de e-mail e uma automação n8n,
 * depois (opcional) esvazie email_config.php / n8n_config.php. Ver
 * docs/limpeza_dev_para_producao.md.
 */

require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/classes/AppSettings.php';

$conn = (new Database())->getConnection();
if (!$conn) {
    fwrite(STDERR, "Sem conexão com o banco.\n");
    exit(1);
}

/** Grava só se a key estiver ausente ou vazia no banco. */
function seed_if_absent(PDO $conn, $key, $value, $group)
{
    $value = (string)$value;
    if ($value === '') {
        return 'pulado (valor de origem vazio)';
    }
    $atual = AppSettings::get($conn, $key, null);
    if ($atual !== null && $atual !== '') {
        return 'mantido (já existe no banco)';
    }
    AppSettings::set($conn, $key, $value, $group);
    return 'GRAVADO';
}

// ── SMTP (de email_config.php) ──────────────────────────────────────────────
$emailCfgPath = __DIR__ . '/../../includes/config/email_config.php';
if (is_file($emailCfgPath)) {
    require_once $emailCfgPath;
}
$smtpMap = array(
    'smtp_host'       => defined('SMTP_HOST')       ? SMTP_HOST       : '',
    'smtp_port'       => defined('SMTP_PORT')       ? (string)SMTP_PORT : '',
    'smtp_auth'       => defined('SMTP_AUTH')       ? (SMTP_AUTH ? '1' : '0') : '',
    'smtp_user'       => defined('SMTP_USER')       ? SMTP_USER       : '',
    'smtp_pass'       => defined('SMTP_PASS')       ? SMTP_PASS       : '',
    'smtp_secure'     => defined('SMTP_SECURE')     ? SMTP_SECURE     : '',
    'smtp_from_email' => defined('EMAIL_FROM')      ? EMAIL_FROM      : '',
    'smtp_from_name'  => defined('EMAIL_FROM_NAME') ? EMAIL_FROM_NAME : '',
);
echo "== SMTP (grupo smtp) ==\n";
foreach ($smtpMap as $k => $v) {
    echo "  $k: " . seed_if_absent($conn, $k, $v, 'smtp') . "\n";
}

// ── n8n (de n8n_config.php) ─────────────────────────────────────────────────
$n8nCfgPath = __DIR__ . '/../../includes/config/n8n_config.php';
$n8nCfg = is_file($n8nCfgPath) ? (array)(require $n8nCfgPath) : array();
$n8nMap = array(
    'n8n_api_token'           => $n8nCfg['api_token']                ?? '',
    'n8n_encryption_key'      => $n8nCfg['encryption_key']           ?? '',
    'n8n_password_link_ttl'   => isset($n8nCfg['password_link_ttl_minutes']) ? (string)$n8nCfg['password_link_ttl_minutes'] : '',
    'n8n_password_task_limit' => isset($n8nCfg['password_task_limit']) ? (string)$n8nCfg['password_task_limit'] : '',
);
echo "== n8n (grupo n8n) ==\n";
foreach ($n8nMap as $k => $v) {
    echo "  $k: " . seed_if_absent($conn, $k, $v, 'n8n') . "\n";
}

echo "\nConcluído.\n";
