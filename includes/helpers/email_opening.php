<?php
/**
 * email_opening.php — dispara e-mails de "abertura de chamado".
 *
 * Para o solicitante: confirmação do chamado criado.
 * Para o suporte:    notificação para auditoria/triagem.
 * Cada envio respeita o toggle email_send_opening_{user,support}.
 *
 * Idempotente: pode ser chamado de qualquer fluxo de criação de chamado.
 */

require_once __DIR__ . '/email_template.php';
require_once __DIR__ . '/email_dispatch.php';
require_once __DIR__ . '/../classes/AppSettings.php';
require_once __DIR__ . '/../classes/EmailLog.php';
require_once __DIR__ . '/../api/email/enviar_email_simples.php';

if (!function_exists('email_dispatch_opening')) {
    /**
     * @param PDO  $conn
     * @param int  $ticketId  ID do chamado recém-criado
     * @return array status por destinatário [{user: bool, support: bool}]
     */
    function email_dispatch_opening(PDO $conn, int $ticketId): array
    {
        $out = ['user' => null, 'support' => null];
        if ($ticketId <= 0) { return $out; }

        try {
            $stmt = $conn->prepare("
                SELECT c.id, c.assunto, c.descricao, c.status, c.usuario_id,
                       u.nome  AS sol_nome,
                       u.email AS sol_email
                FROM chamados c
                LEFT JOIN usuarios u ON u.id = c.usuario_id
                WHERE c.id = ? LIMIT 1
            ");
            $stmt->execute([$ticketId]);
            $c = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$c) { return $out; }
        } catch (Throwable $e) {
            EmailLog::record('opening', 'fail', ['error' => 'lookup falhou: ' . $e->getMessage(), 'extra' => ['ticket_id' => $ticketId]]);
            return $out;
        }

        $assuntoSafe = htmlspecialchars((string)$c['assunto'],   ENT_QUOTES, 'UTF-8');
        $nomeSafe    = htmlspecialchars((string)$c['sol_nome'],  ENT_QUOTES, 'UTF-8');
        $descSafe    = nl2br(htmlspecialchars((string)$c['descricao'], ENT_QUOTES, 'UTF-8'));
        $statusSafe  = htmlspecialchars((string)$c['status'],    ENT_QUOTES, 'UTF-8');

        $color = email_color_for_user($conn, (int)$c['usuario_id']);

        // ── (C.2) USUÁRIO — confirmação de abertura ──
        if (email_dispatch_allowed($conn, 'opening', 'user') && !empty($c['sol_email'])) {
            EmailLog::record('opening', 'ini', ['to' => $c['sol_email'], 'user_id' => (int)$c['usuario_id'], 'extra' => ['ticket_id' => $ticketId, 'recipient' => 'user']]);

            $bodyUser = '<p style="margin:0 0 12px;">Olá <strong>' . $nomeSafe . '</strong>,</p>'
                      . '<p style="margin:0 0 16px;">Seu chamado foi recebido e está na fila de atendimento. Você será notificado quando houver progresso.</p>'
                      . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:6px 0;font-size:14px;">'
                      . '<tr><td style="padding:6px 0;color:#64748b;width:120px;">Chamado</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">#' . (int)$ticketId . '</td></tr>'
                      . '<tr><td style="padding:6px 0;color:#64748b;">Assunto</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $assuntoSafe . '</td></tr>'
                      . '<tr><td style="padding:6px 0;color:#64748b;">Status</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $statusSafe . '</td></tr>'
                      . '</table>';

            $htmlUser = email_render_html(
                'Chamado #' . $ticketId . ' aberto — ' . $statusSafe,
                'Chamado aberto',
                $bodyUser,
                $color,
                ['status_badge' => ['label' => 'Aberto', 'kind' => 'info']]
            );
            $r = enviarEmailSMTP((string)$c['sol_email'], 'Chamado #' . $ticketId . ' aberto', $htmlUser, (string)$c['sol_nome']);
            $out['user'] = !empty($r['success']);
            EmailLog::record('opening', $out['user'] ? 'ok' : 'fail', [
                'to' => $c['sol_email'], 'user_id' => (int)$c['usuario_id'],
                'error' => $out['user'] ? null : ($r['message'] ?? '(sem detalhe)'),
                'extra' => ['ticket_id' => $ticketId, 'recipient' => 'user'],
            ]);
        } else {
            EmailLog::record('opening', 'skip', ['to' => $c['sol_email'] ?? null, 'extra' => ['ticket_id' => $ticketId, 'recipient' => 'user', 'reason' => 'toggle off ou sem e-mail']]);
        }

        // ── (C.1) SUPORTE — notificação para triagem ──
        if (email_dispatch_allowed($conn, 'opening', 'support')) {
            $supportEmail = (string)AppSettings::get($conn, 'tihelpdesk_archive_email', 'tihelpdesk@cohab.mg.gov.br');
            if (filter_var($supportEmail, FILTER_VALIDATE_EMAIL)) {
                EmailLog::record('opening', 'ini', ['to' => $supportEmail, 'extra' => ['ticket_id' => $ticketId, 'recipient' => 'support']]);

                $bodySup = '<p style="margin:0 0 12px;">Novo chamado aberto. Detalhes para triagem:</p>'
                         . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:6px 0;font-size:14px;">'
                         . '<tr><td style="padding:6px 0;color:#64748b;width:120px;">Chamado</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">#' . (int)$ticketId . '</td></tr>'
                         . '<tr><td style="padding:6px 0;color:#64748b;">Solicitante</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $nomeSafe . ' &lt;' . htmlspecialchars((string)$c['sol_email'], ENT_QUOTES, 'UTF-8') . '&gt;</td></tr>'
                         . '<tr><td style="padding:6px 0;color:#64748b;">Assunto</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $assuntoSafe . '</td></tr>'
                         . '<tr><td style="padding:6px 0;color:#64748b;">Status</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $statusSafe . '</td></tr>'
                         . '</table>'
                         . '<div style="margin-top:14px;padding:14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">'
                         . '<div style="font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.3px;margin-bottom:6px;">Descrição</div>'
                         . '<div style="font-size:14px;color:#1e293b;line-height:1.6;">' . $descSafe . '</div>'
                         . '</div>';

                $htmlSup = email_render_html(
                    '[Triagem] Chamado #' . $ticketId . ' — ' . $assuntoSafe,
                    'Novo chamado na fila',
                    $bodySup,
                    $color,
                    ['status_badge' => ['label' => 'Triagem', 'kind' => 'warning']]
                );
                $r = enviarEmailSMTP($supportEmail, '[Triagem] Chamado #' . $ticketId . ' — ' . (string)$c['assunto'], $htmlSup, 'TI Helpdesk');
                $out['support'] = !empty($r['success']);
                EmailLog::record('opening', $out['support'] ? 'ok' : 'fail', [
                    'to' => $supportEmail,
                    'error' => $out['support'] ? null : ($r['message'] ?? '(sem detalhe)'),
                    'extra' => ['ticket_id' => $ticketId, 'recipient' => 'support'],
                ]);
            }
        } else {
            EmailLog::record('opening', 'skip', ['extra' => ['ticket_id' => $ticketId, 'recipient' => 'support', 'reason' => 'toggle off']]);
        }

        return $out;
    }
}
