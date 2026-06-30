<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/../../security.php';
    security_require_developer_tools_json();
}

require_once __DIR__ . '/../../phpmailer/PHPMailer.php';
require_once __DIR__ . '/../../phpmailer/SMTP.php';
require_once __DIR__ . '/../../phpmailer/Exception.php';
require_once __DIR__ . '/../../config/email_config.php'; // fallback (defines SMTP_*)
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/SystemMailer.php';
require_once __DIR__ . '/../../classes/EmailLog.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/** Config SMTP DB-first (grupo smtp) com fallback para email_config.php. */
function enviar_email_smtp_cfg() {
    $conn = null;
    try { $conn = (new Database())->getConnection(); } catch (Throwable $e) {}
    return SystemMailer::getSmtpConfig($conn);
}

function enviarEmail_Simples($para, $assunto, $mensagemHTML, $paraNome, $mensagemTexto) {
    $mail = new PHPMailer(true);
    $smtp = enviar_email_smtp_cfg();

    try {
        $mail->isSMTP();
        $mail->Host          = $smtp['host'];
        $mail->SMTPAuth      = $smtp['auth'];
        $mail->Username      = $smtp['user'];
        $mail->Password      = $smtp['pass'];
        $mail->Port          = $smtp['port'];
        $mail->SMTPSecure    = $smtp['secure'];
        $mail->Timeout       = 30;
        $mail->SMTPKeepAlive = true;
        $mail->CharSet       = 'UTF-8';

        $mail->setFrom($smtp['from_email'], $smtp['from_name']);

        if (is_array($para)) {
            foreach ($para as $email => $nome) {
                $mail->addAddress($email, $nome ?: '');
            }
        } else {
            $mail->addAddress($para, $paraNome);
        }

        $mail->addReplyTo($smtp['from_email'], 'Suporte GLPI');
        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body    = $mensagemHTML;
        $mail->AltBody = !empty($mensagemTexto) ? $mensagemTexto : strip_tags($mensagemHTML);

        $mail->addCustomHeader('X-Mailer', 'PHPMailer/GLPI');
        $mail->addCustomHeader('X-Priority', '3');

        $mail->send();

        error_log("[enviar_email.php] E-mail enviado com sucesso para: $para");
        EmailLog::record('smtp', 'ok', ['to' => is_array($para) ? array_key_first($para) : $para, 'extra' => ['subject' => $assunto, 'via' => 'enviarEmail_Simples']]);
        return ['success' => true, 'message' => ''];

    } catch (Exception $e) {
        error_log("[enviar_email.php] Erro ao enviar para: $para — " . $mail->ErrorInfo);
        EmailLog::record('smtp', 'fail', ['to' => is_array($para) ? array_key_first($para) : $para, 'error' => $mail->ErrorInfo ?: $e->getMessage(), 'extra' => ['subject' => $assunto, 'via' => 'enviarEmail_Simples', 'host' => $smtp['host'] ?? '?']]);
        return ['success' => false, 'message' => $mail->ErrorInfo];
    }
}

function enviarEmail($para, $assunto, $mensagemHTML, $paraNome = '', $anexo = null) {
    $mail = new PHPMailer(true);
    $smtp = enviar_email_smtp_cfg();

    try {
        $mail->isSMTP();
        $mail->Host          = $smtp['host'];
        $mail->SMTPAuth      = $smtp['auth'];
        $mail->Username      = $smtp['user'];
        $mail->Password      = $smtp['pass'];
        $mail->Port          = $smtp['port'];
        $mail->SMTPSecure    = $smtp['secure'];
        $mail->Timeout       = 30;
        $mail->SMTPKeepAlive = true;
        $mail->CharSet       = 'UTF-8';

        $mail->setFrom($smtp['from_email'], $smtp['from_name']);

        if (is_array($para)) {
            foreach ($para as $email => $nome) {
                $mail->addAddress($email, $nome ?: '');
            }
        } else {
            $mail->addAddress($para, $paraNome);
        }

        $mail->addReplyTo($smtp['from_email'], 'Suporte GLPI');
        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body    = $mensagemHTML;
        $mail->AltBody = strip_tags($mensagemHTML);

        $mail->addCustomHeader('X-Mailer', 'PHPMailer/GLPI');
        $mail->addCustomHeader('X-Priority', '3');

        if ($anexo && file_exists($anexo)) {
            $mail->addAttachment($anexo);
        }

        $mail->send();

        error_log("[enviar_email.php] E-mail enviado com sucesso para: $para");
        EmailLog::record('smtp', 'ok', ['to' => is_array($para) ? array_key_first($para) : $para, 'extra' => ['subject' => $assunto, 'via' => 'enviarEmail']]);
        return ['success' => true, 'message' => ''];

    } catch (Exception $e) {
        error_log("[enviar_email.php] Erro ao enviar para: $para — " . $mail->ErrorInfo);
        EmailLog::record('smtp', 'fail', ['to' => is_array($para) ? array_key_first($para) : $para, 'error' => $mail->ErrorInfo ?: $e->getMessage(), 'extra' => ['subject' => $assunto, 'via' => 'enviarEmail', 'host' => $smtp['host'] ?? '?']]);
        return ['success' => false, 'message' => $mail->ErrorInfo];
    }
}
