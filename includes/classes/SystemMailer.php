<?php
require_once __DIR__ . '/../config/email_config.php';
require_once __DIR__ . '/../phpmailer/PHPMailer.php';
require_once __DIR__ . '/../phpmailer/SMTP.php';
require_once __DIR__ . '/../phpmailer/Exception.php';
require_once __DIR__ . '/EmailLog.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class SystemMailer
{
    /**
     * Retorna config SMTP: banco tem prioridade, fallback para constantes do email_config.php.
     * @param PDO|null $conn
     * @return array
     */
    public static function getSmtpConfig($conn = null)
    {
        $db = array();
        if ($conn instanceof PDO) {
            if (!class_exists('AppSettings')) {
                require_once __DIR__ . '/AppSettings.php';
            }
            try {
                $db = AppSettings::getGroup($conn, 'smtp');
            } catch (Exception $e) {
                // fallback silencioso
            }
        }

        return array(
            'host'       => isset($db['smtp_host'])       && $db['smtp_host'] !== ''       ? $db['smtp_host']       : (defined('SMTP_HOST')       ? SMTP_HOST       : 'localhost'),
            'port'       => isset($db['smtp_port'])       && $db['smtp_port'] !== ''       ? (int)$db['smtp_port']  : (defined('SMTP_PORT')       ? (int)SMTP_PORT  : 25),
            'auth'       => isset($db['smtp_auth'])       && $db['smtp_auth'] !== ''       ? filter_var($db['smtp_auth'], FILTER_VALIDATE_BOOLEAN) : (defined('SMTP_AUTH') ? (bool)SMTP_AUTH : false),
            'user'       => isset($db['smtp_user'])       && $db['smtp_user'] !== ''       ? $db['smtp_user']       : (defined('SMTP_USER')       ? SMTP_USER       : ''),
            'pass'       => isset($db['smtp_pass'])       && $db['smtp_pass'] !== ''       ? $db['smtp_pass']       : (defined('SMTP_PASS')       ? SMTP_PASS       : ''),
            'secure'     => isset($db['smtp_secure'])     && $db['smtp_secure'] !== ''     ? $db['smtp_secure']     : (defined('SMTP_SECURE')     ? SMTP_SECURE     : ''),
            'from_email' => isset($db['smtp_from_email']) && $db['smtp_from_email'] !== '' ? $db['smtp_from_email'] : (defined('EMAIL_FROM')      ? EMAIL_FROM      : 'suporte@localhost'),
            'from_name'  => isset($db['smtp_from_name'])  && $db['smtp_from_name'] !== ''  ? $db['smtp_from_name']  : (defined('EMAIL_FROM_NAME') ? EMAIL_FROM_NAME : 'Sistema GLPI'),
        );
    }

    /**
     * @param array  $recipients  ['email@a.com' => 'Nome'] ou ['email@a.com']
     * @param string $subject
     * @param string $html
     * @param string $text        Texto plano (opcional, gerado automaticamente se omitido)
     * @param array  $attachments [['path' => '...', 'name' => '...']]
     * @param PDO|null $conn      Se fornecido, usa config SMTP do banco
     */
    public static function send(array $recipients, $subject, $html, $text = '', array $attachments = array(), $conn = null)
    {
        $validRecipients = self::normalizeRecipients($recipients);
        if (!$validRecipients) {
            return array('success' => false, 'message' => 'Nenhum destinatário válido informado.');
        }

        $cfg  = self::getSmtpConfig($conn);
        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host     = $cfg['host'];
            $mail->Port     = $cfg['port'];
            $mail->SMTPAuth = $cfg['auth'];
            $mail->CharSet  = 'UTF-8';
            $mail->Timeout  = 30;

            if ($cfg['secure'] !== '') {
                $mail->SMTPSecure = $cfg['secure'];
            }

            if ($mail->SMTPAuth) {
                $mail->Username = $cfg['user'];
                $mail->Password = $cfg['pass'];
            }

            $mail->setFrom($cfg['from_email'], $cfg['from_name']);
            $mail->addReplyTo($cfg['from_email'], $cfg['from_name']);

            foreach ($validRecipients as $email => $name) {
                $mail->addAddress($email, $name);
            }

            foreach ($attachments as $attachment) {
                $path = (string)($attachment['path'] ?? '');
                if ($path !== '' && is_file($path)) {
                    $mail->addAttachment($path, (string)($attachment['name'] ?? basename($path)));
                }
            }

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $html;
            $mail->AltBody = $text !== '' ? $text : strip_tags(str_replace(array('<br>', '<br/>', '<br />'), PHP_EOL, $html));
            $mail->addCustomHeader('X-Mailer', 'GLPI System Mailer');

            $mail->send();
            // Registra cada destinatário individualmente para diagnóstico fino no painel
            foreach (array_keys($validRecipients) as $rcpt) {
                EmailLog::record('smtp', 'ok', ['to' => $rcpt, 'extra' => ['subject' => $subject, 'via' => 'SystemMailer']]);
            }
            return array('success' => true, 'message' => 'E-mail enviado com sucesso.');
        } catch (Exception $e) {
            error_log('[MAILER] Falha ao enviar e-mail: ' . $mail->ErrorInfo . ' | ' . $e->getMessage());
            foreach (array_keys($validRecipients) as $rcpt) {
                EmailLog::record('smtp', 'fail', [
                    'to'    => $rcpt,
                    'error' => $mail->ErrorInfo ?: $e->getMessage(),
                    'extra' => ['subject' => $subject, 'via' => 'SystemMailer', 'host' => $cfg['host'] ?? '?'],
                ]);
            }
            return array('success' => false, 'message' => $mail->ErrorInfo ?: $e->getMessage());
        }
    }

    public static function splitRecipients($value)
    {
        $parts      = preg_split('/[;,]+/', (string)$value) ?: array();
        $recipients = array();

        foreach ($parts as $part) {
            $email = trim($part);
            if ($email !== '') {
                $recipients[$email] = '';
            }
        }

        return $recipients;
    }

    private static function normalizeRecipients(array $recipients)
    {
        $valid = array();

        foreach ($recipients as $email => $name) {
            if (is_int($email)) {
                $email = (string)$name;
                $name  = '';
            }

            $email = trim((string)$email);
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $valid[$email] = trim((string)$name);
            }
        }

        return $valid;
    }
}
