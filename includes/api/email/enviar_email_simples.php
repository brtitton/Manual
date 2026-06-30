<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/../../security.php';
    security_require_developer_tools_json();
}

require_once __DIR__ . '/../../config/email_config.php'; // fallback (defines SMTP_*)
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/SystemMailer.php';
require_once __DIR__ . '/../../classes/EmailLog.php';
require_once __DIR__ . '/../../phpmailer/PHPMailer.php';
require_once __DIR__ . '/../../phpmailer/SMTP.php';
require_once __DIR__ . '/../../phpmailer/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function enviarEmailSMTP($para, $assunto, $mensagemHTML, $paraNome = '', $mensagemTexto = '') {
    $mail = new PHPMailer(true);

    // DB-first: config SMTP do banco (grupo smtp); arquivo email_config.php é fallback.
    $conn = null;
    try { $conn = (new Database())->getConnection(); } catch (Throwable $e) {}
    $smtp = SystemMailer::getSmtpConfig($conn);

    try {
        $mail->isSMTP();
        $mail->Host       = $smtp['host'];
        $mail->SMTPAuth   = $smtp['auth'];
        $mail->Username   = $smtp['user'];
        $mail->Password   = $smtp['pass'];
        $mail->Port       = $smtp['port'];
        $mail->SMTPSecure = $smtp['secure'];
        $mail->Timeout    = 30;

        $mail->SMTPKeepAlive = true;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom($smtp['from_email'], $smtp['from_name']);
        $mail->addAddress($para, $paraNome);
        $mail->addReplyTo($smtp['from_email'], $smtp['from_name']);

        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body    = $mensagemHTML;

        if (!empty($mensagemTexto)) {
            $mail->AltBody = $mensagemTexto;
        } else {
            $mail->AltBody = strip_tags($mensagemHTML);
        }

        $mail->addCustomHeader('X-Mailer', 'PHPMailer/GLPI');
        $mail->addCustomHeader('X-Priority', '3');

        $mail->send();

        error_log("E-mail enviado com sucesso para: $para");
        EmailLog::record('smtp', 'ok', ['to' => $para, 'extra' => ['subject' => $assunto]]);
        return ['success' => true, 'message' => ''];

    } catch (Exception $e) {
        error_log("Erro PHPMailer: " . $mail->ErrorInfo);
        error_log("Erro ao enviar para: $para - " . $e->getMessage());
        EmailLog::record('smtp', 'fail', [
            'to'    => $para,
            'error' => $mail->ErrorInfo ?: $e->getMessage(),
            'extra' => ['subject' => $assunto, 'host' => $smtp['host'] ?? '?'],
        ]);
        return ['success' => false, 'message' => $mail->ErrorInfo];
    }
}
