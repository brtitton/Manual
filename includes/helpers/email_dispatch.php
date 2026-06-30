<?php
/**
 * email_dispatch.php — Toggle central de quais e-mails o sistema envia.
 *
 * Cada chamada de envio (atualizar_status, enviar_recuperacao, openticket,
 * performance) consulta email_dispatch_allowed() ANTES de chamar enviarEmailSMTP.
 *
 * As flags ficam em app_settings (grupo 'email_dispatch') e são editadas no
 * painel admin → Configurações de Envio de E-mail.
 *
 * Convenção do nome: email_send_<evento>_<destinatario>
 *   eventos:        resolved | recovery | opening | performance
 *   destinatários:  support | user
 *
 * Recuperação→usuário NÃO tem flag (sempre envia — quebraria o login).
 */

if (!function_exists('email_dispatch_allowed')) {
    /**
     * @param PDO|null $conn
     * @param string   $event       Um de: resolved, recovery, opening, performance
     * @param string   $recipient   Um de: support, user
     * @param bool     $default     Valor se a chave não existir (default true = manter compatibilidade)
     */
    function email_dispatch_allowed(?PDO $conn, string $event, string $recipient, bool $default = true): bool
    {
        // Caso especial: usuário sempre recebe sua própria recuperação de senha.
        if ($event === 'recovery' && $recipient === 'user') {
            return true;
        }
        if (!$conn) { return $default; }
        if (!class_exists('AppSettings')) {
            require_once __DIR__ . '/../classes/AppSettings.php';
        }
        $key = 'email_send_' . $event . '_' . $recipient;
        try {
            $val = AppSettings::get($conn, $key, $default ? '1' : '0');
            return (string)$val === '1';
        } catch (Throwable $e) {
            return $default;
        }
    }
}

if (!function_exists('email_dispatch_defaults')) {
    /** Defaults usados no painel quando ainda não há registro em app_settings. */
    function email_dispatch_defaults(): array
    {
        return array(
            'email_send_resolved_support'    => '1',
            'email_send_resolved_user'       => '1',
            'email_send_recovery_support'    => '1',
            'email_send_opening_support'     => '1',
            'email_send_opening_user'        => '1',
            'email_send_performance_support' => '1',
            // (E) Excesso de tentativas de acesso — alerta de segurança crítico
            'email_send_authblock_support'   => '1',
            'email_send_authblock_user'      => '1',
        );
    }
}
