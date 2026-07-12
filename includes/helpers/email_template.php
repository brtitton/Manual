<?php
/**
 * email_template.php — Helper de e-mails transacionais padronizados.
 *
 * Premissa: TODO e-mail enviado pelo sistema deve usar este template para manter
 * identidade visual (cor do tema do destinatário, marca COHAB, layout consistente).
 * Cores hex vêm da paleta de includes/js/custom-colors.js (mantida em sincronia).
 *
 * Uso:
 *   require_once __DIR__ . '/../helpers/email_template.php';
 *   $color = email_color_for_user($conn, $usuarioId);            // tema do destinatário
 *   $html  = email_render_html(
 *       'Atualização do chamado',                                  // pré-título / header
 *       'Chamado #538 resolvido',                                  // título principal
 *       '<p>Olá ' . htmlspecialchars($nome) . ',</p>...',           // corpo HTML
 *       $color,
 *       [
 *           'status_badge' => ['label' => 'Resolvido', 'kind' => 'success'],
 *           'footer_note'  => 'Cópia de arquivo — chamado #538…',
 *       ]
 *   );
 */

if (!function_exists('email_color_for_user')) {
    /**
     * Retorna a paleta de cor do usuário (ou default 'green') para uso em e-mails.
     * @return array{key:string,primary:string,dark:string,soft:string}
     */
    function email_color_for_user(?PDO $conn, $userId): array
    {
        $key = 'green';
        try {
            if ($conn && $userId) {
                $stmt = $conn->prepare("SELECT preference_value FROM user_preferences WHERE user_id = ? AND preference_key = 'color' LIMIT 1");
                $stmt->execute([(int)$userId]);
                $val = $stmt->fetchColumn();
                if ($val) { $key = (string)$val; }
            }
        } catch (Throwable $e) { /* silencioso — usa default */ }

        $palette = email_color_palette();
        $hit = $palette[$key] ?? $palette['green'];
        // Tom "soft" (~12% opacidade) calculado em hex
        $hit['soft'] = email_color_with_alpha_hex($hit['primary'], 0.10);
        $hit['key']  = $key;
        return $hit;
    }
}

if (!function_exists('email_color_palette')) {
    /** Espelho PHP da paleta de includes/js/custom-colors.js (manter sincronizado). */
    function email_color_palette(): array
    {
        return [
            'blue'     => ['primary' => '#2f86d3', 'dark' => '#236db0'],
            'green'    => ['primary' => '#10b981', 'dark' => '#059669'],
            'purple'   => ['primary' => '#8b5cf6', 'dark' => '#7c3aed'],
            'red'      => ['primary' => '#ef4444', 'dark' => '#dc2626'],
            'orange'   => ['primary' => '#f97316', 'dark' => '#ea580c'],
            'pink'     => ['primary' => '#ec4899', 'dark' => '#db2777'],
            'amber'    => ['primary' => '#f59e0b', 'dark' => '#d97706'],
            'lime'     => ['primary' => '#84cc16', 'dark' => '#65a30d'],
            'cyan'     => ['primary' => '#06b6d4', 'dark' => '#0891b2'],
            'teal'     => ['primary' => '#14b8a6', 'dark' => '#0d9488'],
            'indigo'   => ['primary' => '#6366f1', 'dark' => '#4f46e5'],
            'sky'      => ['primary' => '#0ea5e9', 'dark' => '#0284c7'],
            'slate'    => ['primary' => '#64748b', 'dark' => '#475569'],
            'emerald'  => ['primary' => '#059669', 'dark' => '#047857'],
            'rose'     => ['primary' => '#f43f5e', 'dark' => '#e11d48'],
            'gold'     => ['primary' => '#d59b2d', 'dark' => '#b8821c'],
        ];
    }
}

if (!function_exists('email_color_with_alpha_hex')) {
    /** Mistura cor com branco para gerar tom "soft" (compatível com Outlook). */
    function email_color_with_alpha_hex(string $hex, float $alpha): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6) { return '#eef4fb'; }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $r = (int)round($r * $alpha + 255 * (1 - $alpha));
        $g = (int)round($g * $alpha + 255 * (1 - $alpha));
        $b = (int)round($b * $alpha + 255 * (1 - $alpha));
        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }
}

if (!function_exists('email_render_html')) {
    /**
     * Monta o HTML padronizado do e-mail.
     *
     * @param string $preheader  Texto curto exibido como preview no cliente de e-mail
     * @param string $title      Título principal mostrado no header
     * @param string $bodyHtml   Corpo HTML já escapado (usar htmlspecialchars nos dados!)
     * @param array  $color      Resultado de email_color_for_user()
     * @param array  $opts       ['status_badge'=>['label'=>...,'kind'=>'success|info|warning|danger'], 'footer_note'=>string, 'brand'=>string]
     */
    function email_render_html(string $preheader, string $title, string $bodyHtml, array $color, array $opts = []): string
    {
        $primary = $color['primary'] ?? '#10b981';
        $dark    = $color['dark']    ?? '#059669';
        $soft    = $color['soft']    ?? '#e6f7f0';
        $brand   = $opts['brand']    ?? 'COHAB - Sistema GLPI';
        $footer  = $opts['footer_note'] ?? '';

        $badgeHtml = '';
        if (!empty($opts['status_badge']['label'])) {
            $bk = $opts['status_badge']['kind'] ?? 'info';
            $bgMap = [
                'success' => ['#dcfce7', '#166534'],
                'danger'  => ['#fee2e2', '#991b1b'],
                'warning' => ['#fef3c7', '#92400e'],
                'info'    => [$soft,     $dark],
            ];
            [$bg, $fg] = $bgMap[$bk] ?? $bgMap['info'];
            $label = htmlspecialchars($opts['status_badge']['label'], ENT_QUOTES, 'UTF-8');
            $badgeHtml = '<span style="display:inline-block;padding:4px 12px;background:' . $bg . ';color:' . $fg . ';border-radius:999px;font-size:12px;font-weight:700;letter-spacing:.2px;">' . $label . '</span>';
        }

        $preheaderSafe = htmlspecialchars($preheader, ENT_QUOTES, 'UTF-8');
        $titleSafe     = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $brandSafe     = htmlspecialchars($brand, ENT_QUOTES, 'UTF-8');

        // SVG inline (check-circle) — compatível com a maioria dos clientes modernos.
        $icon = '<svg width="32" height="32" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" style="display:block">'
              . '<circle cx="12" cy="12" r="10" fill="#ffffff"/>'
              . '<path d="M9 12.5l2.2 2.2L15.5 10" stroke="' . $primary . '" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" fill="none"/>'
              . '</svg>';

        return ''
        . '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>' . $titleSafe . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">'
        // Preheader (oculto, aparece como preview no inbox)
        . '<div style="display:none;font-size:1px;color:#f4f6f8;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;">' . $preheaderSafe . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f6f8;padding:24px 12px;">'
        . '<tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:620px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 4px 14px rgba(15,23,42,.06);">'
        // Header com gradient da cor do tema
        . '<tr><td align="center" bgcolor="' . $primary . '" style="background:linear-gradient(135deg,' . $primary . ' 0%,' . $dark . ' 100%);background-color:' . $primary . ';padding:28px 24px;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto 12px;">'
        . '<tr><td bgcolor="#ffffff" align="center" valign="middle" width="56" height="56" style="background-color:#ffffff;border-radius:50%;width:56px;height:56px;text-align:center;line-height:56px;">' . $icon . '</td></tr>'
        . '</table>'
        . '<h1 style="margin:0;font-size:20px;font-weight:700;color:#ffffff;font-family:Arial,Helvetica,sans-serif;">' . $titleSafe . '</h1>'
        . '<p style="margin:4px 0 0;font-size:13px;color:#ffffff;opacity:.9;">' . $brandSafe . '</p>'
        . '</td></tr>'
        // Badge (opcional)
        . ($badgeHtml ? '<tr><td style="padding:18px 28px 0;">' . $badgeHtml . '</td></tr>' : '')
        // Corpo
        . '<tr><td style="padding:18px 28px 8px;font-size:14px;line-height:1.65;color:#1e293b;">' . $bodyHtml . '</td></tr>'
        // Linha divisória
        . '<tr><td style="padding:0 28px;"><div style="border-top:1px solid #e2e8f0;"></div></td></tr>'
        // Rodapé
        . '<tr><td style="padding:14px 28px 22px;font-size:12px;color:#64748b;line-height:1.55;">'
        . ($footer ? '<div style="margin-bottom:6px;">' . htmlspecialchars($footer, ENT_QUOTES, 'UTF-8') . '</div>' : '')
        . 'Este é um e-mail automático — não responda diretamente. Em caso de dúvidas, acesse o sistema para abrir um novo chamado.'
        . '</td></tr>'
        . '</table>'
        . '</td></tr></table>'
        . '</body></html>';
    }
}

if (!function_exists('contratos_ensure_confirmacao_email_template')) {
    /**
     * Garante que o template interno de confirmação de e-mail (_confirmacao_email)
     * exista na tabela contratos_email_template. Se não existir, cria automaticamente.
     * Retorna o registro do template.
     */
    function contratos_ensure_confirmacao_email_template(PDO $conn): ?array
    {
        $nome = '_confirmacao_email';
        $stmt = $conn->prepare('SELECT * FROM contratos_email_template WHERE nome = ? LIMIT 1');
        $stmt->execute([$nome]);
        $tpl = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($tpl) {
            return $tpl;
        }

        $assunto = 'Confirme seu e-mail — COHAB';
        $corpo   = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f6f8;padding:24px 12px;font-family:Arial,Helvetica,sans-serif;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 4px 14px rgba(15,23,42,.06);">'
            . '<tr><td style="background:#2563eb;padding:24px;text-align:center;">'
            . '<h2 style="margin:0;font-size:20px;color:#ffffff;">Confirme seu e-mail</h2>'
            . '</td></tr>'
            . '<tr><td style="padding:28px;font-size:14px;line-height:1.65;color:#1e293b;">'
            . '<p>Olá <strong>{nome}</strong>,</p>'
            . '<p>Recebemos uma solicitação para envio de documentos para o seu e-mail. Para continuar, confirme que este endereço pertence a você clicando no botão abaixo:</p>'
            . '<p style="text-align:center;margin:28px 0;">'
            . '<a href="{link_validacao}" style="display:inline-block;background:#2563eb;color:#ffffff;padding:14px 28px;border-radius:8px;text-decoration:none;font-weight:600;font-size:15px;">Confirmar meu e-mail</a>'
            . '</p>'
            . '<p style="color:#64748b;font-size:13px;">Se você não solicitou este envio, ignore esta mensagem.</p>'
            . '</td></tr>'
            . '<tr><td style="padding:14px 28px;font-size:12px;color:#64748b;border-top:1px solid #e2e8f0;">'
            . 'Este é um e-mail automático — não responda diretamente.'
            . '</td></tr>'
            . '</table>'
            . '</td></tr>'
            . '</table>';

        $insert = $conn->prepare('INSERT INTO contratos_email_template (nome, canal, protocolo_tipo, assunto, corpo_html, arquivo_anexo, anexo_modo, link_externo, link_modo) VALUES (?,?,?,?,?,?,?,?,?)');
        $insert->execute([$nome, 'email', '', $assunto, $corpo, '', 'fixo', '', 'fixo']);

        $stmt = $conn->prepare('SELECT * FROM contratos_email_template WHERE nome = ? LIMIT 1');
        $stmt->execute([$nome]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
