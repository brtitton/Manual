<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../helpers/email_template.php';
security_require_login_redirect('../../../Index.php');

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}

if (!Permissions::isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

$payload     = json_decode(file_get_contents('php://input'), true) ?? [];
$csrf        = $payload['csrf_token'] ?? '';
$ids         = array_map('intval', (array)($payload['ids'] ?? []));
$template_id = (int)($payload['template_id'] ?? 0);

if ($csrf !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token inválido.']);
    exit;
}

if (!$ids || $template_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'IDs ou template inválidos.']);
    exit;
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/SystemMailer.php';
require_once __DIR__ . '/../../classes/EmailValidator.php';
require_once __DIR__ . '/../../classes/EmailConfirmados.php';
require_once __DIR__ . '/../../classes/EmailLog.php';
require_once __DIR__ . '/_boleto_link.php';

$db   = new Database();
$conn = $db->getConnection();

if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'Falha na conexão.']);
    exit;
}

// Buscar template principal
$stmtTpl = $conn->prepare('SELECT * FROM contratos_email_template WHERE id=?');
$stmtTpl->execute([$template_id]);
$tpl = $stmtTpl->fetch(PDO::FETCH_ASSOC);

if (!$tpl) {
    echo json_encode(['success' => false, 'message' => 'Template não encontrado.']);
    exit;
}

// Garante template interno de confirmação de e-mail (double opt-in). Se não existir, cria.
$tplConfirmacao = contratos_ensure_confirmacao_email_template($conn);

// Montar anexo e link PDF fixos do template (usados quando anexo_modo/link_modo = 'fixo')
$attachmentsFixo  = [];
$linkPdfGeradoFixo = '';
if ($tpl['arquivo_anexo'] !== '') {
    $absPath = realpath(__DIR__ . '/../../../' . $tpl['arquivo_anexo']);
    $baseDir = realpath(__DIR__ . '/../../docs/contratos_anexos/') . DIRECTORY_SEPARATOR;
    if ($absPath && strpos($absPath, $baseDir) === 0 && is_file($absPath)) {
        $attachmentsFixo[]  = ['path' => $absPath, 'name' => basename($absPath)];
        $linkPdfGeradoFixo  = boleto_gerar_link(basename($absPath))['url'];
    }
}

/** Resolve o PDF já vinculado a UM contrato (arquivo_pdf pode estar em formato
 *  curto ou longo — ver feedback_utf8... não, ver bug corrigido em editar_contrato.php). */
function resolverPdfContrato(string $arquivoPdf): ?string {
    if ($arquivoPdf === '') return null;
    $base     = realpath(__DIR__ . '/../../docs/contratos_anexos/');
    $basename = basename(str_replace('\\', '/', $arquivoPdf));
    $absFile  = $base ? realpath($base . DIRECTORY_SEPARATOR . $basename) : false;
    return ($absFile && strpos($absFile, $base) === 0) ? $absFile : null;
}

// Filtrar IDs válidos
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmtContatos = $conn->prepare("SELECT * FROM whatsapp_contratos WHERE id IN ($placeholders)");
$stmtContatos->execute($ids);
$contatos = $stmtContatos->fetchAll(PDO::FETCH_ASSOC);

$enviados = 0;
$erros    = 0;
$retidos  = 0;
$detalhes = [];

$stmtUpd    = $conn->prepare('UPDATE whatsapp_contratos SET status_email=?, data_envio_email=NOW(), observacao=? WHERE id=?');
$stmtRetido = $conn->prepare('UPDATE whatsapp_contratos SET status_email=?, data_envio_email=NOW(), observacao=?, retido_email_ate=? WHERE id=?');

$aguardando = 0; // e-mails de validação enviados (double opt-in) — principal ainda não

foreach ($contatos as $c) {
    // Retenção do canal E-MAIL (não a genérica): já enviado nesta janela e o
    // link ainda válido — não reencaminha o principal até expirar.
    if (!empty($c['retido_email_ate']) && $c['retido_email_ate'] >= date('Y-m-d')) {
        $retidos++;
        $detalhes[] = ['id' => $c['id'], 'nome' => $c['nome_titular'], 'status' => 'retido', 'msg' => 'Retido (e-mail) até ' . $c['retido_email_ate'] . '.'];
        continue;
    }

    $email = trim($c['email']);
    $val   = EmailValidator::validar($email);
    if (!$val['ok']) {
        $email = trim($c['email_2']); // tenta o secundário
        $val   = EmailValidator::validar($email);
    }
    if (!$val['ok']) {
        $stmtUpd->execute(['erro', $val['motivo'], $c['id']]);
        EmailLog::record('contrato_lote', 'fail', ['to' => $email, 'error' => $val['motivo'], 'extra' => ['id' => (int)$c['id']]]);
        $erros++;
        $detalhes[] = ['id' => $c['id'], 'nome' => $c['nome_titular'], 'status' => 'erro', 'msg' => $val['motivo']];
        continue;
    }

    // Double opt-in: se o endereço nunca validou o e-mail, envia PRIMEIRO um
    // e-mail de validação com link — não envia o principal e NÃO marca retido.
    if (!EmailConfirmados::jaConfirmado($conn, $email)) {
        $linkValidacao = validacao_email_gerar_link($email, boleto_parse_date($c['link_exp_date'] ?? ''));
        $nomeHtml = htmlspecialchars($c['nome_titular'] ?? 'Titular');
        $corpoVal = '<!DOCTYPE html>'
            . '<html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>Confirme seu e-mail</title></head>'
            . '<body style="margin:0;padding:0;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#f4f6f8;padding:24px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="480" cellspacing="0" cellpadding="0" border="0" style="background:#ffffff;border-radius:10px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.08);">'
            . '<tr><td style="background:#2563eb;padding:24px;text-align:center;">'
            . '<h1 style="margin:0;color:#ffffff;font-size:20px;font-weight:700;">COHAB</h1>'
            . '</td></tr>'
            . '<tr><td style="padding:32px 28px;color:#334155;font-size:15px;line-height:1.6;">'
            . '<p style="margin-top:0;">Olá, <strong>' . $nomeHtml . '</strong>.</p>'
            . '<p>Para começar a receber as comunicações da COHAB neste endereço de e-mail, confirme que ele pertence a você.</p>'
            . '<p style="text-align:center;margin:32px 0;">'
            . '<a href="' . htmlspecialchars($linkValidacao) . '" style="display:inline-block;background:#2563eb;color:#ffffff;padding:14px 28px;border-radius:8px;text-decoration:none;font-weight:600;font-size:15px;">Confirmar meu e-mail</a>'
            . '</p>'
            . '<p style="font-size:13px;color:#64748b;margin-bottom:0;">Se você não reconhece este contato, ignore esta mensagem. O link expira em 60 dias.</p>'
            . '</td></tr>'
            . '<tr><td style="background:#f8fafc;padding:16px 28px;text-align:center;font-size:12px;color:#94a3b8;">'
            . 'COHAB — Companhia de Habitação de Minas Gerais'
            . '</td></tr>'
            . '</table></td></tr></table></body></html>';

        // Usa template interno quando cadastrado; fallback para o HTML acima.
        if ($tplConfirmacao) {
            $corpoVal = str_replace(
                ['{nome}', '{link_validacao}'],
                [$nomeHtml, htmlspecialchars($linkValidacao)],
                $tplConfirmacao['corpo_html']
            );
        }

        $assuntoConfirmacao = $tplConfirmacao['assunto'] ?? 'Confirme seu e-mail — COHAB';
        $rv = SystemMailer::send([$email => $c['nome_titular']], $assuntoConfirmacao, $corpoVal, '', [], $conn);
        if ($rv['success']) {
            $stmtUpd->execute(['aguardando', 'E-mail de validação enviado — aguardando confirmação do titular.', $c['id']]);
            EmailLog::record('contrato_validacao', 'ok', ['to' => $email, 'extra' => ['id' => (int)$c['id']]]);
            $aguardando++;
            $detalhes[] = ['id' => $c['id'], 'nome' => $c['nome_titular'], 'status' => 'aguardando', 'msg' => 'Validação enviada; principal sai após confirmação.'];
        } else {
            $stmtUpd->execute(['erro', substr((string)$rv['message'], 0, 200), $c['id']]);
            EmailLog::record('contrato_validacao', 'fail', ['to' => $email, 'error' => $rv['message'], 'extra' => ['id' => (int)$c['id']]]);
            $erros++;
            $detalhes[] = ['id' => $c['id'], 'nome' => $c['nome_titular'], 'status' => 'erro', 'msg' => $rv['message']];
        }
        continue;
    }

    // Anexo: fixo do template OU o PDF já vinculado a este contrato específico
    $attachments = $attachmentsFixo;
    $arquivoPdfContrato = null;
    if ($tpl['anexo_modo'] === 'contrato') {
        $attachments = [];
        $arquivoPdfContrato = resolverPdfContrato($c['arquivo_pdf'] ?? '');
        if ($arquivoPdfContrato) {
            $attachments[] = ['path' => $arquivoPdfContrato, 'name' => basename($arquivoPdfContrato)];
        }
    }

    // Link PDF: fixo (link_externo do template ou o gerado do arquivo fixo) OU
    // o link já vinculado a este contrato (o mesmo usado no WhatsApp/boleto)
    $linkPdf = $tpl['link_externo'] !== '' ? $tpl['link_externo'] : $linkPdfGeradoFixo;
    if ($tpl['link_modo'] === 'contrato') {
        $arquivoParaLink = $arquivoPdfContrato ?: resolverPdfContrato($c['arquivo_pdf'] ?? '');
        $linkPdf = $arquivoParaLink
            ? boleto_gerar_link(basename($arquivoParaLink), boleto_parse_date($c['link_exp_date'] ?? ''))['url']
            : '';
    }

    $linkConfirmacao = confirmacao_gerar_link((int)$c['id'], boleto_parse_date($c['link_exp_date'] ?? ''));

    // Substituição de variáveis no template
    $corpo   = str_replace(
        ['{nome}', '{contrato}', '{protocolo}', '{whatsapp}', '{cpf}', '{email}', '{telefone}', '{link_pdf}', '{link_externo}', '{link_confirmacao}'],
        [
            htmlspecialchars($c['nome_titular']),
            htmlspecialchars($c['numero_contrato']),
            htmlspecialchars($c['protocolo']),
            htmlspecialchars($c['whatsapp']),
            htmlspecialchars($c['cpf'] ?? ''),
            htmlspecialchars($email),
            htmlspecialchars($c['telefone'] ?? ''),
            htmlspecialchars($linkPdf),
            htmlspecialchars($tpl['link_externo']),
            htmlspecialchars($linkConfirmacao),
        ],
        $tpl['corpo_html']
    );
    $assunto = str_replace(
        ['{nome}', '{contrato}', '{protocolo}', '{cpf}'],
        [$c['nome_titular'], $c['numero_contrato'], $c['protocolo'], $c['cpf'] ?? ''],
        $tpl['assunto']
    );

    $result = SystemMailer::send([$email => $c['nome_titular']], $assunto, $corpo, '', $attachments, $conn);

    if ($result['success']) {
        // Retém o canal E-MAIL até o link expirar — evita reencaminhar o
        // principal numa 2ª carga enquanto o link já enviado ainda vale.
        if ($c['arquivo_pdf'] !== '' && !empty($c['link_exp_date'])) {
            $stmtRetido->execute(['enviado', null, $c['link_exp_date'], $c['id']]);
        } else {
            $stmtUpd->execute(['enviado', null, $c['id']]);
        }
        EmailLog::record('contrato_lote', 'ok', ['to' => $email, 'extra' => ['id' => (int)$c['id'], 'template' => $template_id]]);
        $enviados++;
        $detalhes[] = ['id' => $c['id'], 'nome' => $c['nome_titular'], 'status' => 'enviado'];
    } else {
        $stmtUpd->execute(['erro', substr($result['message'], 0, 200), $c['id']]);
        EmailLog::record('contrato_lote', 'fail', ['to' => $email, 'error' => $result['message'], 'extra' => ['id' => (int)$c['id']]]);
        $erros++;
        $detalhes[] = ['id' => $c['id'], 'nome' => $c['nome_titular'], 'status' => 'erro', 'msg' => $result['message']];
    }
}

echo json_encode([
    'success'    => true,
    'message'    => "Enviados: $enviados | Aguardando validação: $aguardando | Retidos: $retidos | Erros: $erros",
    'enviados'   => $enviados,
    'aguardando' => $aguardando,
    'retidos'    => $retidos,
    'erros'      => $erros,
    'detalhes'   => $detalhes,
]);
