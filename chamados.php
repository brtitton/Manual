<?php
require_once __DIR__ . "/includes/security.php";
security_require_login_redirect("Index.php");
header('Content-Type: text/html; charset=UTF-8');
require_once "includes/config/database.php";
require_once __DIR__ . "/includes/environment.php";
require_once __DIR__ . "/includes/scheduled_tickets.php";
require_once __DIR__ . "/includes/audit.php";
require_once __DIR__ . "/includes/classes/ConfidentialTickets.php";
require_once __DIR__ . "/includes/sla.php";

require_once "includes/config/email_config.php";
require_once "includes/api/email/enviar_email.php";

/* Funciona 
require_once "includes/api/enviar_email_simples.php"; */


$db = new Database();
$conn = $db->getConnection();
require_once __DIR__ . '/includes/components/perf_poll_inject.php';
try {
    ConfidentialTickets::ensureSchema($conn);
} catch (Throwable $e) {
    error_log('Erro ao preparar estrutura de chamados sigilosos em chamados.php: ' . $e->getMessage());
}
$slaRulesMap = [];
try {
    $slaRulesMap = sla_get_rules_map($conn);
} catch (Throwable $e) {
    error_log("[chamados.php][SLA][ERRO] " . $e->getMessage());
}

/** =========================
 *  BLOQUEIO SEM LOGIN
 *  ========================= */
$user_id = Permissions::currentUserId();

/** =========================
 *  CSRF
 *  ========================= */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

/** =========================
 *  DADOS DO USUÁRIO
 *  ========================= */
$userNome  = 'Usuário';
$userEmail = 'Sem email';
$userCargo = 'Cargo';
$userNivel = 'usuario';
$userFoto  = 'includes/logos/profile-img.png';
$userLogin = '-';
$userGrupo = '';


// =========================
// AUTO-ABERTURA DE CHAMADOS AGENDADOS
// =========================
try {
    $linhas = scheduled_tickets_reopen_due($conn);

    if ($linhas > 0) {
        error_log("[chamados.php][AUTO-ABERTURA] {$linhas} chamado(s) reaberto(s) automaticamente.");
    }
} catch (Throwable $e) {
    error_log("[chamados.php][AUTO-ABERTURA][ERRO] " . $e->getMessage());
}

try {
    $stmtUser = $conn->prepare("
        SELECT nome, email, usuario, nivel, cargo, foto, grupo
        FROM usuarios
        WHERE id = :id
        LIMIT 1
    ");
    $stmtUser->bindValue(':id', (int)$user_id, PDO::PARAM_INT);
    $stmtUser->execute();

    $userData = $stmtUser->fetch(PDO::FETCH_ASSOC);

    if ($userData) {
        $userNome  = $userData['nome'] ?? $userNome;
        $userEmail = $userData['email'] ?? $userEmail;
        $userCargo = $userData['cargo'] ?? $userCargo;
        $userNivel = $userData['nivel'] ?? $userNivel;
        $userFoto  = !empty($userData['foto']) ? $userData['foto'] : $userFoto;
        $userLogin = $userData['usuario'] ?? $userLogin;
        $userGrupo = $userData['grupo'] ?? $userGrupo;
    }
} catch (Throwable $e) {
    // mantém valores padrão
}

/** =========================
 *  PERMISSÃO
 *  ========================= */
$userLevelRaw = strtolower(trim((string)$userNivel));
$cargoRaw     = strtolower(trim((string)$userCargo));
$cargoNorm    = str_replace(['.', ' '], '', $cargoRaw);

$isAdmin = Permissions::isAdminLevel($userNivel);
$isDeveloper = Permissions::isDeveloperLevel($userNivel);
$isTI = Permissions::isTechnicianLevel($userNivel) || Permissions::isTechnicalCargo($userCargo);
$canViewAllTickets = Permissions::canManageTicketsFor($userNivel, $userCargo);
$canManageTickets = $canViewAllTickets;
$podeGerenciarChamado = $canManageTickets;
$podeAcessarSigiloso = ConfidentialTickets::groupAllowsAccess($userGrupo);

/** =========================
 *  HELPERS
 *  ========================= */
function normalizaUrgenciaClasse($valor): string {
    $raw = strtolower(trim((string)$valor));
    $norm = @iconv('UTF-8', 'ASCII//TRANSLIT', $raw);
    if ($norm === false) {
        $norm = $raw;
    }
    $norm = preg_replace('/[^a-z]/', '', $norm);

    $map = [
        'baixa'   => 'baixa',
        'baixo'   => 'baixa',
        'low'     => 'baixa',
        'media'   => 'media',
        'medio'   => 'media',
        'average' => 'media',
        'alta'    => 'alta',
        'alto'    => 'alta',
        'high'    => 'alta',
        'urgente' => 'alta',
    ];

    return $map[$norm] ?? 'media';
}

function badgeUrgenciaClasse($valor): string {
    $base = normalizaUrgenciaClasse($valor);
    return $base === 'alta' ? 'urgente' : $base;
}

function handleImageUpload(?array $file, string $subFolder = 'uploads/chamados/chat'): ?string {
    if (!$file || empty($file['tmp_name'])) {
        return null;
    }

    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    if (empty($file['size']) || $file['size'] > 10 * 1024 * 1024) {
        return null;
    }

    if (!is_uploaded_file($file['tmp_name']) || !is_readable($file['tmp_name'])) {
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/bmp'  => 'bmp',
        'image/x-ms-bmp' => 'bmp',
        'application/pdf'  => 'pdf',
        'application/x-pdf' => 'pdf',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        return null;
    }

    $safeSubFolder = trim(str_replace('\\', '/', $subFolder), '/');
    if ($safeSubFolder === '' || strpos($safeSubFolder, '..') !== false) {
        return null;
    }

    $ext = $allowed[$mime];
    $dir = __DIR__ . '/' . $safeSubFolder;

    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    $prefix = $ext === 'pdf' ? 'pdf_' : 'img_';
    $name = $prefix . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $path = $dir . '/' . $name;

    if (!move_uploaded_file($file['tmp_name'], $path)) {
        return null;
    }

    return $safeSubFolder . '/' . $name;
}

function anexoExtensao(string $caminho): string {
    $path = parse_url($caminho, PHP_URL_PATH);
    return strtolower(pathinfo((string)$path, PATHINFO_EXTENSION));
}

function anexoEhImagem(string $caminho): bool {
    return in_array(anexoExtensao($caminho), ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true);
}

function anexoEhPdf(string $caminho): bool {
    return anexoExtensao($caminho) === 'pdf';
}

function anexoUrlVisualizacao(string $caminho): string {
    return 'includes/api/chamados/visualizar_anexo.php?' . http_build_query(['path' => $caminho]);
}

function renderAnexoChamado(string $caminho, string $titulo = 'Anexo'): void {
    $href = htmlspecialchars(anexoUrlVisualizacao($caminho), ENT_QUOTES, 'UTF-8');
    $nome = htmlspecialchars(basename(parse_url($caminho, PHP_URL_PATH) ?: $caminho), ENT_QUOTES, 'UTF-8');
    $arquivoLocal = realpath(__DIR__ . '/' . ltrim(str_replace('\\', '/', $caminho), '/'));
    $baseUploads = realpath(__DIR__ . '/uploads/chamados');

    if (!$arquivoLocal || !$baseUploads || strpos($arquivoLocal, $baseUploads) !== 0 || !is_file($arquivoLocal)) {
        echo '<div class="chat-anexo-file chat-anexo-missing">';
        echo '<span class="material-symbols-outlined">broken_image</span>';
        echo '<span class="chat-anexo-file-info">';
        echo '<strong>Anexo não encontrado</strong>';
        echo '<small>' . $nome . '</small>';
        echo '</span>';
        echo '</div>';
        return;
    }

    if (anexoEhImagem($caminho)) {
        echo '<a href="' . $href . '" target="_blank" rel="noopener noreferrer">';
        echo '<img src="' . $href . '" alt="' . htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') . '" class="chat-anexo-img">';
        echo '</a>';
        return;
    }

    if (anexoEhPdf($caminho)) {
        echo '<a href="' . $href . '" target="_blank" rel="noopener noreferrer" class="chat-anexo-file chat-anexo-pdf">';
        echo '<span class="material-symbols-outlined">picture_as_pdf</span>';
        echo '<span class="chat-anexo-file-info">';
        echo '<strong>Visualizar PDF</strong>';
        echo '<small>' . $nome . '</small>';
        echo '</span>';
        echo '<span class="material-symbols-outlined chat-anexo-open">open_in_new</span>';
        echo '</a>';
        return;
    }

    echo '<a href="' . $href . '" target="_blank" rel="noopener noreferrer" class="chat-anexo-file">';
    echo '<span class="material-symbols-outlined">attach_file</span>';
    echo '<span class="chat-anexo-file-info">';
    echo '<strong>Abrir arquivo</strong>';
    echo '<small>' . $nome . '</small>';
    echo '</span>';
    echo '<span class="material-symbols-outlined chat-anexo-open">open_in_new</span>';
    echo '</a>';
}

function getAutorAtualizacao(): string {
    return trim(
        $_SESSION['user_name']
        ?? $_SESSION['username']
        ?? $_SESSION['usuario']
        ?? 'Usuário'
    );
}

function usuarioPodeVerChamado(PDO $conn, int $chamadoId, int $userId, bool $canViewAllTickets): bool {
    $stmt = $conn->prepare("SELECT id, usuario_id, is_confidential FROM chamados WHERE id = ? LIMIT 1");
    $stmt->execute([$chamadoId]);
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket) {
        return false;
    }

    if (ConfidentialTickets::isTicketConfidential($ticket)) {
        return ConfidentialTickets::currentUserCanViewTicket($conn, $ticket);
    }

    if ($canViewAllTickets) {
        return true;
    }

    return (int)($ticket['usuario_id'] ?? 0) === $userId;
}

/** =========================
 *  POST DO CHAT
 *  ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['chamado_id'])) {
    
	if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['flash_message'] = 'Ação inválida. Recarregue a página e tente novamente.';
        $_SESSION['flash_type']    = 'error';
        header('Location: chamados.php');
        exit;
    }

    $chamadoId = (int)($_POST['chamado_id'] ?? 0);
    $mensagem  = trim($_POST['mensagematualizacao'] ?? '');
    $autor     = getAutorAtualizacao();

	// Variaveis envio email simples
	$emailsAdicionais = $_POST['emails_adicionais'] ?? '';
	$listaEmails = array_filter(array_map('trim', explode(',', $emailsAdicionais)));
	
    // Reagendamento
    $dataReagendamento = trim((string)($_POST['data_reagendamento'] ?? ''));
    $dataAgendamentoFormatada = null;

    if ($chamadoId <= 0) {
        $_SESSION['flash_message'] = "Chamado inválido.";
        $_SESSION['flash_type'] = "error";
        header("Location: chamados.php?ticket=" . $chamadoId);
        exit;
    }

    if (!usuarioPodeVerChamado($conn, $chamadoId, (int)$user_id, $canViewAllTickets)) {
        $_SESSION['flash_message'] = "Você não tem permissão para interagir com este chamado.";
        $_SESSION['flash_type'] = "error";
        header("Location: chamados.php?ticket=" . $chamadoId);
        exit;
    }

    if ($dataReagendamento !== '') {
        $dataAgendamento = DateTime::createFromFormat('Y-m-d\TH:i', $dataReagendamento);
        $errosData = DateTime::getLastErrors();

        if (!$dataAgendamento || ($errosData !== false && ($errosData['warning_count'] > 0 || $errosData['error_count'] > 0))) {
            $_SESSION['flash_message'] = "Data de agendamento inválida.";
            $_SESSION['flash_type'] = "error";
            header("Location: chamados.php?ticket=" . $chamadoId);
            exit;
        }

        if ($dataAgendamento <= new DateTime()) {
            $_SESSION['flash_message'] = "A data de agendamento deve ser futura.";
            $_SESSION['flash_type'] = "error";
            header("Location: chamados.php?ticket=" . $chamadoId);
            exit;
        }

        $dataAgendamentoFormatada = $dataAgendamento->format('Y-m-d H:i:s');

        if ($mensagem === '') {
            $mensagem = "Chamado agendado para " . $dataAgendamento->format('d/m/Y H:i') . ".";
        }
    }

    $anexoAtualizacao = handleImageUpload($_FILES['anexo_atualizacao'] ?? null, 'uploads/chamados/chat');

    if ($mensagem === '' && empty($anexoAtualizacao) && $dataAgendamentoFormatada === null) {
        $_SESSION['flash_message'] = "Digite uma mensagem ou envie um arquivo.";
        $_SESSION['flash_type'] = "error";
        header("Location: chamados.php?ticket=" . $chamadoId);
        exit;
    }

	try {
        $stmtInsert = $conn->prepare("
            INSERT INTO atualizacoes_chamado (chamado_id, autor, mensagem, anexo, data)
            VALUES (:chamado_id, :autor, :mensagem, :anexo, NOW())
        ");

        $stmtInsert->execute([
            ':chamado_id' => $chamadoId,
            ':autor'      => $autor,
            ':mensagem'   => $mensagem,
            ':anexo'      => $anexoAtualizacao
        ]);

		// =========================
		// REAGENDAMENTO DO CHAMADO
		// =========================
		if ($dataAgendamentoFormatada !== null && $chamadoId > 0) {

			error_log("[chamados.php] Reagendamento recebido: " . $dataReagendamento);

			$stmtUpdate = $conn->prepare("
				UPDATE chamados
				SET 
					data_agendamento = :data,
					data_atualizacao = NOW(),
					updated_at = NOW(),
					status = 'AGENDADO'
				WHERE id = :id
			");

			$stmtUpdate->execute([
				':data' => $dataAgendamentoFormatada,
				':id'   => $chamadoId
			]);

            audit_log($conn, 'ticket_schedule', 'ticket', $chamadoId, 'Chamado agendado para ' . $dataAgendamentoFormatada, [
                'data_agendamento' => $dataAgendamentoFormatada
            ]);

			error_log("[chamados.php][REAGENDADO] Chamado {$chamadoId} atualizado para {$dataAgendamentoFormatada}");
		}

		// =========================
		// ENVIO DE EMAIL PROFISSIONAL
		// =========================

		// Checkbox solicitante
		$enviarSolicitante = isset($_POST['enviar_solicitante']);
		error_log("[chamados.php] EnviarSolicitante: " . ($enviarSolicitante ? 'sim' : 'não'));

		// Buscar email do solicitante (você já tem no array $chamado)
		//$emailSolicitante = $chamado['solicitante_email'] ?? '';
		//$nomeSolicitante  = $chamado['solicitante_nome'] ?? 'Solicitante';

		$stmtChamado = $conn->prepare("
			SELECT 
				c.id,
				c.assunto,
				c.descricao,
				c.status,
				c.urgencia,
				c.prioridade,
				COALESCE(NULLIF(ua.nome, ''), NULLIF(c.responsavel, ''), 'Não atribuído') AS responsavel,
				c.data_criacao,
				c.usuario_id,
				us.nome  AS solicitante_nome,
				us.email AS solicitante_email
			FROM chamados c
			LEFT JOIN usuarios us ON us.id = c.usuario_id
			LEFT JOIN usuarios ua ON ua.id = c.atendente_id
			WHERE c.id = :id
			LIMIT 1
		");

		$stmtChamado->bindValue(':id', $chamadoId, PDO::PARAM_INT);
		$stmtChamado->execute();

		$chamadoEmail = $stmtChamado->fetch(PDO::FETCH_ASSOC);

		$emailSolicitante = $chamadoEmail['solicitante_email'] ?? '';
		$nomeSolicitante  = $chamadoEmail['solicitante_nome'] ?? 'Solicitante';
		$statusEmail = trim((string)($chamadoEmail['status'] ?? ''));
		$prioridadeEmail = trim((string)($chamadoEmail['prioridade'] ?? $chamadoEmail['urgencia'] ?? ''));
		$responsavelEmail = trim((string)($chamadoEmail['responsavel'] ?? ''));
		$statusEmail = $statusEmail !== '' ? $statusEmail : 'Não informado';
		$prioridadeEmail = $prioridadeEmail !== '' ? $prioridadeEmail : 'Não informada';
		$responsavelEmail = $responsavelEmail !== '' ? $responsavelEmail : 'Não atribuído';

		$nomeSolicitanteHtml = htmlspecialchars($nomeSolicitante, ENT_QUOTES, 'UTF-8');
		$assuntoChamadoHtml = htmlspecialchars((string)($chamadoEmail['assunto'] ?? ''), ENT_QUOTES, 'UTF-8');
		$statusEmailHtml = htmlspecialchars($statusEmail, ENT_QUOTES, 'UTF-8');
		$prioridadeEmailHtml = htmlspecialchars($prioridadeEmail, ENT_QUOTES, 'UTF-8');
		$responsavelEmailHtml = htmlspecialchars($responsavelEmail, ENT_QUOTES, 'UTF-8');
		$dataCriacaoEmailHtml = htmlspecialchars((string)($chamadoEmail['data_criacao'] ?? ''), ENT_QUOTES, 'UTF-8');
		$autorEmailHtml = htmlspecialchars((string)$autor, ENT_QUOTES, 'UTF-8');
		$stmtHistorico = $conn->prepare("
		    SELECT autor, mensagem, data
		    FROM atualizacoes_chamado
		    WHERE chamado_id = :id
		    ORDER BY data ASC
		");

		$stmtHistorico->bindValue(':id', $chamadoId, PDO::PARAM_INT);
		$stmtHistorico->execute();

		$historico = $stmtHistorico->fetchAll(PDO::FETCH_ASSOC);

		$historicoHTML = "";

		foreach ($historico as $h) {
		    $historicoHTML .= "
		        <div style='margin-bottom:10px;padding:8px;border-left:3px solid #ccc;'>
		            <strong>" . htmlspecialchars((string)$h['autor'], ENT_QUOTES, 'UTF-8') . "</strong> <small>(" . htmlspecialchars((string)$h['data'], ENT_QUOTES, 'UTF-8') . ")</small><br>
		            " . nl2br(htmlspecialchars($h['mensagem'])) . "
		        </div>
		    ";
		}		

		// Lista final de destinatários
		$destinatarios = [];

		// ✔ Se checkbox marcado → adiciona solicitante
		if ($enviarSolicitante && !empty($emailSolicitante)) {
			if (filter_var($emailSolicitante, FILTER_VALIDATE_EMAIL)) {
				$destinatarios[$emailSolicitante] = $nomeSolicitante;
			}
		}

		// ─────────────────────────────────────────────────────────────────
		// MONTAGEM DE DESTINATÁRIOS (Política simplificada — 2026-06-12)
		//
		// Resposta no chat = APENAS quem estiver na lista emails_adicionais.
		// O checkbox "E-mail solicitante" é apenas ATALHO de UX: quando
		// marcado, adiciona o e-mail do solicitante à mesma lista, em vez
		// de manter dois pipelines paralelos. Tudo passa pelo mesmo loop.
		// ─────────────────────────────────────────────────────────────────

		// ⏵ Atalho do checkbox: se marcado, injeta solicitante no array
		if ($enviarSolicitante && !empty($emailSolicitante)) {
		    $emailSolicitanteNorm = strtolower(trim($emailSolicitante));
		    if (filter_var($emailSolicitanteNorm, FILTER_VALIDATE_EMAIL)
		        && !in_array($emailSolicitanteNorm, $listaEmails, true)) {
		        $listaEmails[] = $emailSolicitanteNorm;
		    }
		}

		// ⏵ Único pipeline: processa todos da lista (manuais + atalho)
		foreach ($listaEmails as $email) {
		    $email = strtolower(trim($email));
		    if (empty($email)) continue;

		    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
		        continue;
		    }

		    if (!isset($destinatarios[$email])) {
		        // Nome usado no e-mail: solicitante recebe nome real; outros sem nome
		        $destinatarios[$email] = ($email === strtolower(trim($emailSolicitante)))
		            ? ($nomeSolicitante ?? '')
		            : '';
		    } else {
		    }
		}

		// Só envia se tiver alguém
		if (!empty($destinatarios)) {
			$assuntoEmail = "Atualização do Chamado #{$chamadoId} - " . ($chamadoEmail['assunto'] ?? '');

			require_once __DIR__ . '/includes/helpers/email_template.php';
			$colorChat = email_color_for_user($conn, (int)($chamadoEmail['usuario_id'] ?? 0));

			$descricaoChat = nl2br(htmlspecialchars((string)($chamadoEmail['descricao'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$mensagemChat  = nl2br(htmlspecialchars((string)$mensagem, ENT_QUOTES, 'UTF-8'));

			$bodyChat = '<p style="margin:0 0 14px;">Há uma nova atualização no seu chamado.</p>'
			          . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:6px 0 14px;font-size:14px;">'
			          . '<tr><td style="padding:6px 0;color:#64748b;width:140px;">Solicitante</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $nomeSolicitanteHtml . '</td></tr>'
			          . '<tr><td style="padding:6px 0;color:#64748b;">Status</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $statusEmailHtml . '</td></tr>'
			          . '<tr><td style="padding:6px 0;color:#64748b;">Assunto</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $assuntoChamadoHtml . '</td></tr>'
			          . '<tr><td style="padding:6px 0;color:#64748b;">Prioridade</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $prioridadeEmailHtml . '</td></tr>'
			          . '<tr><td style="padding:6px 0;color:#64748b;">Responsável</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $responsavelEmailHtml . '</td></tr>'
			          . '<tr><td style="padding:6px 0;color:#64748b;">Aberto em</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $dataCriacaoEmailHtml . '</td></tr>'
			          . '</table>'
			          . '<div style="margin-top:14px;padding:12px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">'
			          . '<div style="font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.3px;margin-bottom:6px;">Descrição inicial</div>'
			          . '<div style="font-size:14px;color:#1e293b;line-height:1.6;">' . $descricaoChat . '</div>'
			          . '</div>'
			          . '<div style="margin-top:14px;padding:12px 14px;background:' . $colorChat['soft'] . ';border:1px solid ' . $colorChat['primary'] . ';border-left-width:4px;border-radius:8px;">'
			          . '<div style="font-size:12px;color:' . $colorChat['dark'] . ';text-transform:uppercase;letter-spacing:.3px;margin-bottom:6px;">Nova atualização — ' . htmlspecialchars($autorEmailHtml, ENT_QUOTES, 'UTF-8') . ' · ' . date('d/m/Y H:i') . '</div>'
			          . '<div style="font-size:14px;color:#1e293b;line-height:1.6;">' . $mensagemChat . '</div>'
			          . '</div>'
			          . ($historicoHTML ? '<div style="margin-top:14px;padding:12px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;"><div style="font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.3px;margin-bottom:6px;">Histórico</div><div style="font-size:13px;color:#475569;line-height:1.5;">' . $historicoHTML . '</div></div>' : '');

			$corpoEmail = email_render_html(
				'Atualização no chamado #' . (int)$chamadoId,
				'Atualização do chamado #' . (int)$chamadoId,
				$bodyChat,
				$colorChat,
				['status_badge' => ['label' => $statusEmailHtml ?: 'Atualização', 'kind' => 'info']]
			);


			// 🔥 Caminho do anexo (IMPORTANTE)
			$caminhoAnexo = null;
			if (!empty($anexoAtualizacao)) {
				$tmpPath = __DIR__ . '/' . $anexoAtualizacao;

				if (file_exists($tmpPath)) {
					$caminhoAnexo = $tmpPath;
				}
			}
			
			$para = $emailSolicitante;
			$assunto = $assuntoEmail;
			$mensagemHTML = $corpoEmail;
			$paraNome = $emailSolicitante;
			//$mensagemTexto = $caminhoAnexo;
			$mensagemTexto = strip_tags($corpoEmail);
			//$retorno = enviarEmail_Simples($para,$assunto,$mensagemHTML,$paraNome,$mensagemTexto);
			if (!empty($destinatarios)) {
				$retorno = enviarEmail_Simples($destinatarios,$assuntoEmail,$corpoEmail,'',$caminhoAnexo);
				if ($retorno['success']) {
					error_log("[chamados.php] Email enviado com sucesso");
				} else {
					error_log("[chamados.php] Falha no envio: " . $retorno['message']);
				}
			} else {
    			error_log("[chamados.php] Lista de destinatários vazia");
			}		

		}
        //$_SESSION['flash_message'] = "Atualização enviada com sucesso.";
		$msg = "Atualização enviada com sucesso.";
		if (!empty($destinatarios)) {
			$msg .= " E-mail enviado para " . count($destinatarios) . " destinatário(s).";
		}
		$_SESSION['flash_message'] = $msg;

        $_SESSION['flash_type'] = "success";
        header("Location: chamados.php?ticket=" . $chamadoId);
        exit;
    } catch (Throwable $e) {
		error_log("[chamados.php][ERRO] " . $e->getMessage());
        $_SESSION['flash_message'] = "Erro ao enviar atualização: " . $e->getMessage();
        $_SESSION['flash_type'] = "error";
        header("Location: chamados.php?ticket=" . $chamadoId);
        exit;
    }
}

/** =========================
 *  FILTROS + PAGINAÇÃO
 *  ========================= */
$_perPageAllowed = [20, 40, 50, 0]; // 0 = todos
$perPage = (int)($_GET['per_page'] ?? 20);
if (!in_array($perPage, $_perPageAllowed, true)) {
    $perPage = 20;
}
$page = max(1, (int)($_GET['page'] ?? 1));

// Filtro de status — espelha o comportamento padrão do JS (oculta FECHADO/RESOLVIDO por padrão)
$filterStatus = strtoupper(trim((string)($_GET['status'] ?? '')));
$validStatuses = ['ABERTO', 'ATENDIMENTO', 'AGUARDANDO', 'AGENDADO', 'FECHADO'];
if (!in_array($filterStatus, $validStatuses, true)) {
    $filterStatus = '';
}

// WHERE de status: sem filtro → exclui FECHADO/RESOLVIDO; "FECHADO" → inclui ambos
if ($filterStatus === '') {
    $whereStatus = "c.status NOT IN ('FECHADO', 'RESOLVIDO')";
    $statusParams = [];
} elseif ($filterStatus === 'FECHADO') {
    $whereStatus = "c.status IN ('FECHADO', 'RESOLVIDO')";
    $statusParams = [];
} else {
    $whereStatus = "c.status = :status";
    $statusParams = [':status' => $filterStatus];
}

// COUNT com filtro aplicado
if ($canViewAllTickets) {
    $stmtCount = $conn->prepare("SELECT COUNT(*) FROM chamados c WHERE $whereStatus");
    $stmtCount->execute($statusParams);
} else {
    $stmtCount = $conn->prepare("SELECT COUNT(*) FROM chamados c WHERE c.usuario_id = :uid AND $whereStatus");
    $stmtCount->execute(array_merge([':uid' => $user_id], $statusParams));
}
$totalChamados = (int)$stmtCount->fetchColumn();
$totalPages    = ($perPage > 0) ? max(1, (int)ceil($totalChamados / $perPage)) : 1;
$page          = min($page, $totalPages);
$offset        = ($page - 1) * ($perPage > 0 ? $perPage : $totalChamados);

// Tipos únicos para filtro (todos, sem LIMIT) — query separada e leve
if ($canViewAllTickets) {
    $stmtTipos = $conn->query("SELECT DISTINCT tipo_solicitacao FROM chamados WHERE tipo_solicitacao IS NOT NULL AND tipo_solicitacao != '' ORDER BY tipo_solicitacao");
} else {
    $stmtTipos = $conn->prepare("SELECT DISTINCT tipo_solicitacao FROM chamados WHERE usuario_id = ? AND tipo_solicitacao IS NOT NULL AND tipo_solicitacao != '' ORDER BY tipo_solicitacao");
    $stmtTipos->execute([$user_id]);
}
$tiposUnicos = $stmtTipos->fetchAll(PDO::FETCH_COLUMN) ?: [];

/** =========================
 *  BUSCA CHAMADOS (paginado)
 *  ========================= */
if ($canViewAllTickets) {
    $stmt = $conn->prepare("
        SELECT
            c.*,
            us.nome  AS solicitante_nome,
            us.email AS solicitante_email,
            us.foto  AS solicitante_foto,
            ua.nome  AS atendente_nome,
            ua.email AS atendente_email,
            ua.foto  AS atendente_foto
        FROM chamados c
        LEFT JOIN usuarios us ON us.id = c.usuario_id
        LEFT JOIN usuarios ua ON ua.id = c.atendente_id
        WHERE $whereStatus
        ORDER BY c.data_criacao DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($statusParams as $k => $v) { $stmt->bindValue($k, $v); }
    $stmt->bindValue(':limit',  $perPage > 0 ? $perPage : $totalChamados, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset,                                   PDO::PARAM_INT);
    $stmt->execute();
} else {
    $stmt = $conn->prepare("
        SELECT
            c.*,
            us.nome  AS solicitante_nome,
            us.email AS solicitante_email,
            us.foto  AS solicitante_foto,
            ua.nome  AS atendente_nome,
            ua.email AS atendente_email,
            ua.foto  AS atendente_foto
        FROM chamados c
        LEFT JOIN usuarios us ON us.id = c.usuario_id
        LEFT JOIN usuarios ua ON ua.id = c.atendente_id
        WHERE c.usuario_id = :uid AND $whereStatus
        ORDER BY c.data_criacao DESC
        LIMIT :limit OFFSET :offset
    ");
    $stmt->bindValue(':uid', $user_id, PDO::PARAM_INT);
    foreach ($statusParams as $k => $v) { $stmt->bindValue($k, $v); }
    $stmt->bindValue(':limit',  $perPage > 0 ? $perPage : $totalChamados, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset,                                   PDO::PARAM_INT);
    $stmt->execute();
}

$chamados = $stmt->fetchAll(PDO::FETCH_ASSOC);

/** =========================
 *  BUSCA ATUALIZAÇÕES
 *  ========================= */
$atualizacoesPorChamado = [];
$dynamicAnswersPorChamado = [];
$dynamicGridRowsPorChamado = [];
$dynamicAssetGridRowsPorChamado = [];
$dynamicFieldsPorChamado = [];

if (!empty($chamados)) {
    $ids = array_values(array_filter(array_map(fn($c) => isset($c['id']) ? (int)$c['id'] : null, $chamados)));

    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        try {
            $dynamicFormIdsPorChamado = [];
            $formIds = [];
            $hasDynamicFormMotives = false;

            try {
                $stmtHasMotives = $conn->query("SHOW TABLES LIKE 'dynamic_form_motives'");
                $hasDynamicFormMotives = (bool)$stmtHasMotives->fetchColumn();
            } catch (Throwable $e) {
                $hasDynamicFormMotives = false;
            }

            $sqlResolveFormBase = "
                SELECT f.id
                FROM dynamic_forms f
                WHERE f.is_active = 1
                  AND f.ticket_type_id = :ticket_type_id
            ";

            foreach ($chamados as $ticketForForm) {
                $ticketIdForForm = (int)($ticketForForm['id'] ?? 0);
                $ticketTypeId = (int)($ticketForForm['ticket_type_id'] ?? 0);
                $ticketMotiveId = (int)($ticketForForm['ticket_motive_id'] ?? 0);

                if ($ticketIdForForm <= 0 || $ticketTypeId <= 0) {
                    continue;
                }

                if ($hasDynamicFormMotives) {
                    $stmtResolveForm = $conn->prepare($sqlResolveFormBase . "
                      AND (
                        EXISTS (
                            SELECT 1
                            FROM dynamic_form_motives dfm
                            WHERE dfm.form_id = f.id
                              AND dfm.ticket_motive_id = :ticket_motive_id
                        )
                        OR f.ticket_motive_id = :ticket_motive_legacy
                        OR (
                            f.ticket_motive_id IS NULL
                            AND NOT EXISTS (
                                SELECT 1
                                FROM dynamic_form_motives dfm_any
                                WHERE dfm_any.form_id = f.id
                            )
                        )
                      )
                    ORDER BY
                      CASE
                        WHEN EXISTS (
                            SELECT 1
                            FROM dynamic_form_motives dfm_exact
                            WHERE dfm_exact.form_id = f.id
                              AND dfm_exact.ticket_motive_id = :ticket_motive_order
                        ) THEN 0
                        WHEN f.ticket_motive_id = :ticket_motive_legacy_order THEN 1
                        ELSE 2
                      END,
                      f.id DESC
                    LIMIT 1");
                    $stmtResolveForm->execute([
                        ':ticket_type_id' => $ticketTypeId,
                        ':ticket_motive_id' => $ticketMotiveId,
                        ':ticket_motive_legacy' => $ticketMotiveId,
                        ':ticket_motive_order' => $ticketMotiveId,
                        ':ticket_motive_legacy_order' => $ticketMotiveId,
                    ]);
                } else {
                    $stmtResolveForm = $conn->prepare($sqlResolveFormBase . "
                      AND (f.ticket_motive_id = :ticket_motive_id OR f.ticket_motive_id IS NULL)
                    ORDER BY CASE WHEN f.ticket_motive_id = :ticket_motive_order THEN 0 ELSE 1 END, f.id DESC
                    LIMIT 1");
                    $stmtResolveForm->execute([
                        ':ticket_type_id' => $ticketTypeId,
                        ':ticket_motive_id' => $ticketMotiveId,
                        ':ticket_motive_order' => $ticketMotiveId,
                    ]);
                }

                $formId = (int)$stmtResolveForm->fetchColumn();
                if ($formId > 0) {
                    $dynamicFormIdsPorChamado[$ticketIdForForm] = $formId;
                    $formIds[$formId] = true;
                }
            }

            if (!empty($formIds)) {
                $formIdList = array_keys($formIds);
                $formPlaceholders = implode(',', array_fill(0, count($formIdList), '?'));
                $stmtDynamicFields = $conn->prepare("
                    SELECT id, form_id, label, field_key, field_type, is_required, sort_order
                    FROM dynamic_form_fields
                    WHERE form_id IN ($formPlaceholders)
                      AND is_active = 1
                    ORDER BY form_id ASC, sort_order ASC, id ASC
                ");
                $stmtDynamicFields->execute($formIdList);

                $fieldsByForm = [];
                foreach ($stmtDynamicFields->fetchAll(PDO::FETCH_ASSOC) as $fieldRow) {
                    $fieldsByForm[(int)$fieldRow['form_id']][] = $fieldRow;
                }

                foreach ($dynamicFormIdsPorChamado as $ticketIdForForm => $formId) {
                    $dynamicFieldsPorChamado[(int)$ticketIdForForm] = $fieldsByForm[(int)$formId] ?? [];
                }
            }
        } catch (Throwable $e) {
            error_log('Erro ao carregar campos ativos de formulário dinâmico: ' . $e->getMessage());
        }

        $sqlAtual = "
            SELECT *
            FROM atualizacoes_chamado
            WHERE chamado_id IN ($placeholders)
            ORDER BY chamado_id ASC, data ASC
        ";

        $stmtAtual = $conn->prepare($sqlAtual);
        $stmtAtual->execute($ids);

        foreach ($stmtAtual->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cid = (int)$row['chamado_id'];
            $atualizacoesPorChamado[$cid][] = $row;
        }

        try {
            $stmtDynamicAnswers = $conn->prepare("
                SELECT
                    tda.chamado_id,
                    tda.field_id,
                    tda.field_key,
                    tda.value_text,
                    dff.label,
                    dff.field_type
                FROM ticket_dynamic_answers tda
                LEFT JOIN dynamic_form_fields dff ON dff.id = tda.field_id
                WHERE tda.chamado_id IN ($placeholders)
                ORDER BY tda.chamado_id ASC, tda.id ASC
            ");
            $stmtDynamicAnswers->execute($ids);

            foreach ($stmtDynamicAnswers->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cid = (int)$row['chamado_id'];
                $dynamicAnswersPorChamado[$cid][] = array(
                    'field_id' => (int)$row['field_id'],
                    'label' => (string)($row['label'] ?? $row['field_key'] ?? 'Campo'),
                    'answer' => (string)($row['value_text'] ?? ''),
                    'field_type' => (string)($row['field_type'] ?? ''),
                );
            }
        } catch (Throwable $e) {
            error_log('Erro ao carregar respostas de formulário dinâmico: ' . $e->getMessage());
        }

        try {
            $stmtDynamicGridRows = $conn->prepare("
                SELECT
                    chamado_id,
                    field_id,
                    field_key,
                    row_index,
                    usuario_acesso,
                    usuario_nome,
                    usuario_email,
                    usuario_matricula,
                    usuario_setor,
                    tipo_registro,
                    data_inicio,
                    quantidade_dias,
                    data_final,
                    observacao
                FROM ticket_dynamic_grid_rows
                WHERE chamado_id IN ($placeholders)
                ORDER BY chamado_id ASC, field_id ASC, row_index ASC, id ASC
            ");
            $stmtDynamicGridRows->execute($ids);

            foreach ($stmtDynamicGridRows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cid = (int)$row['chamado_id'];
                $fieldId = (int)$row['field_id'];
                if (!isset($dynamicGridRowsPorChamado[$cid])) {
                    $dynamicGridRowsPorChamado[$cid] = [];
                }
                if (!isset($dynamicGridRowsPorChamado[$cid][$fieldId])) {
                    $dynamicGridRowsPorChamado[$cid][$fieldId] = [];
                }
                $dynamicGridRowsPorChamado[$cid][$fieldId][] = $row;
            }
        } catch (Throwable $e) {
            error_log('Erro ao carregar grids de formulário dinâmico: ' . $e->getMessage());
        }

        try {
            $stmtDynamicAssetGridRows = $conn->prepare("
                SELECT
                    chamado_id,
                    field_id,
                    field_key,
                    row_index,
                    usuario_id,
                    usuario_nome,
                    usuario_acesso,
                    usuario_email,
                    patrimonio,
                    mac_address,
                    estacao_origem,
                    ponto_rede_origem,
                    estacao_destino,
                    ponto_rede_destino,
                    telefone
                FROM ticket_dynamic_asset_grid_rows
                WHERE chamado_id IN ($placeholders)
                ORDER BY chamado_id ASC, field_id ASC, row_index ASC, id ASC
            ");
            $stmtDynamicAssetGridRows->execute($ids);

            foreach ($stmtDynamicAssetGridRows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cid = (int)$row['chamado_id'];
                $fieldId = (int)$row['field_id'];
                if (!isset($dynamicAssetGridRowsPorChamado[$cid])) {
                    $dynamicAssetGridRowsPorChamado[$cid] = [];
                }
                if (!isset($dynamicAssetGridRowsPorChamado[$cid][$fieldId])) {
                    $dynamicAssetGridRowsPorChamado[$cid][$fieldId] = [];
                }
                $dynamicAssetGridRowsPorChamado[$cid][$fieldId][] = $row;
            }
        } catch (Throwable $e) {
            error_log('Erro ao carregar grid de equipamento/rede do formulário dinâmico: ' . $e->getMessage());
        }
    }
}

/** =========================
 *  SESSÃO
 *  ========================= */
$userSessionName = $_SESSION['user_name'] ?? $_SESSION['username'] ?? $_SESSION['usuario'] ?? null;
?>

<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>GLPI - Chamados</title>

    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-icons-local.css">
    <script src="includes/debug_console.php?page=chamados.php&v=20260509_debug"></script>
    <link rel="stylesheet" href="<?= css_min('includes/css/app-chamados.css') ?>" />
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <script>
        window.CSRF_TOKEN = <?= json_encode($csrfToken, JSON_UNESCAPED_UNICODE) ?>;
        (function() {
            if (document.documentElement.hasAttribute('data-theme')) return;
            
            var temaSalvo = 'light';
            try { temaSalvo = localStorage.getItem('glpi-theme') || 'light'; } catch (e) {}
            document.documentElement.setAttribute('data-theme', temaSalvo);
        })();
    </script>
<script src="includes/js/sidebar.js" defer></script>
</head>
<body class="<?= htmlspecialchars(function_exists('app_environment_body_class') ? app_environment_body_class() : '', ENT_QUOTES, 'UTF-8') ?>">

<?php if (!empty($_SESSION['flash_message'])):
    $flashMessage = $_SESSION['flash_message'];
    $flashType    = $_SESSION['flash_type'] ?? 'success';
    $flashLink    = !empty($_SESSION['password_reset_link']) ? $_SESSION['password_reset_link'] : null;
    $hasPasswordResetLink = $flashLink !== null;
    unset($_SESSION['flash_message'], $_SESSION['flash_type'], $_SESSION['password_reset_link']);
?>
    <?php if ($hasPasswordResetLink): ?>
        <div class="flash-message flash-<?= $flashType === 'error' ? 'error' : 'success' ?>" id="flashMessage">
            <?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?>
            <a class="password-reset-flash-link" href="<?= htmlspecialchars($flashLink, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">
                Abrir alteração de senha
            </a>
        </div>
    <?php else: ?>
        <!-- Toast centralizado padrão do sistema (mesma cor do tema) -->
        <script src="includes/js/toast.js"></script>
        <script>
            (function () {
                var msg  = <?= json_encode($flashMessage, JSON_UNESCAPED_UNICODE) ?>;
                var type = <?= json_encode($flashType,    JSON_UNESCAPED_UNICODE) ?>;
                function fire() {
                    if (typeof window.showToast === 'function') {
                        window.showToast(msg, type);
                    } else { setTimeout(fire, 50); }
                }
                if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fire);
                else fire();
            })();
        </script>
    <?php endif; ?>
<?php endif; ?>

<?php require_once 'includes/components/sidebar.php'; ?>

<main>
    <div class="page-header">
        <div class="page-header-content">
            <h1>
                <span class="material-icons">assignment</span>
                Chamados
            </h1>
            <p class="page-header-subtitle">Visualize e gerencie todos os chamados do sistema</p>
        </div>
        <div class="page-header-actions">
            <a href="openticket.php" class="page-header-back-btn" style="background:rgba(255,255,255,0.2);">
                <span class="material-icons">add_circle</span>
                Abrir Chamado
            </a>
            <a href="home.php" class="page-header-back-btn">
                <span class="material-icons">arrow_back</span>
                Voltar
            </a>
            <a href="chamados_v2/index.php" class="page-header-back-btn" style="background:rgba(255,255,255,0.2);">
                <span class="material-icons">rocket_launch</span>
                V2
            </a>
        </div>
    </div>

    <div class="filtros-chamados">
        <div class="filtro-grupo filtro-busca">
            <span class="material-symbols-outlined">search</span>
            <input type="text" id="filtroBuscaChamado" placeholder="Pesquisar por assunto, usuário, email, motivo..." />
        </div>

        <div class="filtro-grupo">
            <select id="filtroStatusChamado" data-server-filter="status">
                <option value="" <?= $filterStatus === '' ? 'selected' : '' ?>>Abertos (padrão)</option>
                <option value="ABERTO"      <?= $filterStatus === 'ABERTO'      ? 'selected' : '' ?>>Aberto</option>
                <option value="ATENDIMENTO" <?= $filterStatus === 'ATENDIMENTO' ? 'selected' : '' ?>>Em atendimento</option>
                <option value="AGUARDANDO"  <?= $filterStatus === 'AGUARDANDO'  ? 'selected' : '' ?>>Aguardando</option>
                <option value="AGENDADO"    <?= $filterStatus === 'AGENDADO'    ? 'selected' : '' ?>>Agendado</option>
                <option value="FECHADO"     <?= $filterStatus === 'FECHADO'     ? 'selected' : '' ?>>Fechado/Resolvido</option>
            </select>
        </div>

        <div class="filtro-grupo">
            <select id="filtroUrgenciaChamado">
                <option value="">Todas as urgências</option>
                <option value="baixa">Baixa</option>
                <option value="media">Média</option>
                <option value="alta">Alta</option>
            </select>
        </div>

        <div class="filtro-grupo">
            <select id="filtroTipoChamado">
                <option value="">Todos os tipos</option>
                <?php foreach ($tiposUnicos as $tipo): ?>
                    <option value="<?= htmlspecialchars($tipo, ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($tipo, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="button" class="btn-limpar-filtros" id="btnLimparFiltrosChamados">
            <span class="material-symbols-outlined">filter_alt_off</span>
            Limpar
        </button>
    </div>

    <div class="tickets-section" id="listaChamados">
        <div class="tickets-header">
            <div class="tickets-density-control" aria-label="Modo de visualização da grid">
                <span>Visualização</span>
                <button type="button" class="density-option active" data-density="compact">Compacto</button>
                <button type="button" class="density-option" data-density="comfortable">Confortável</button>
            </div>
        </div>

        <div class="tickets-table-header">
            <span class="th-checkbox"><input type="checkbox" /></span>
            <span class="th-user">
                <span class="material-symbols-outlined">person</span>
                Usuário
            </span>
            <span class="th-ticket">
                <span class="material-symbols-outlined">mail</span>
                Chamado
            </span>
            <span class="th-importance sort-header" data-sort="nivel" title="Ordenar por Nível">
                <span class="material-symbols-outlined">swap_vert</span>
                Nível
                <span class="sort-arrow material-symbols-outlined">unfold_more</span>
            </span>
            <span class="th-status sort-header" data-sort="status" title="Ordenar por Status">
                <span class="material-symbols-outlined">mark_unread_chat_alt</span>
                Status
                <span class="sort-arrow material-symbols-outlined">unfold_more</span>
            </span>
            <span class="th-changed sort-header" data-sort="tempo" title="Ordenar por Tempo">
                <span class="material-symbols-outlined">hourglass_top</span>
                Tempo
                <span class="sort-arrow material-symbols-outlined">unfold_more</span>
            </span>
        </div>

        <div class="tickets-list">
            <?php if (empty($chamados)): ?>
                <div class="aviso-sem-chamados">
                    <span class="material-symbols-outlined" style="font-size: 48px; margin-bottom: 15px; color: var(--custom-primary);">inbox</span>
                    <h3 style="font-size: 22px; margin-bottom: 10px; color: #333;">Nenhum chamado encontrado</h3>
                    <p style="color: #6c757d; margin-bottom: 20px; font-size: 16px;">
                        Não há chamados abertos no momento.
                        <?php if (!$canViewAllTickets): ?>
                            Clique no botão abaixo para abrir seu primeiro chamado.
                        <?php endif; ?>
                    </p>
                    <a href="openticket.php" class="btn-primary" style="display:inline-block;padding:12px 30px;background:var(--custom-primary);color:white;text-decoration:none;border-radius:8px;font-weight:600;">
                        Abrir Chamado
                    </a>
                </div>
            <?php else: ?>
                <?php foreach ($chamados as $chamado): ?>
                    <?php
                    $ticketId = (int)($chamado['id'] ?? 0);
                    $isSigiloso = ConfidentialTickets::isTicketConfidential($chamado);
                    $podeVerSigiloso = ConfidentialTickets::currentUserCanViewTicket($conn, $chamado);
                    $linhaRestrita = $isSigiloso && !$podeVerSigiloso;
                    $avatar = (!empty($chamado['solicitante_foto']))
                        ? htmlspecialchars($chamado['solicitante_foto'], ENT_QUOTES, 'UTF-8')
                        : 'includes/logos/profile-img.png';
                    $urgClass = normalizaUrgenciaClasse($chamado['urgencia'] ?? 'media');
                    $st = str_replace(' ', '-', strtolower((string)($chamado['status'] ?? 'aberto')));
                    $solicitanteNomeLista = $chamado['solicitante_nome'] ?: ($chamado['solicitante'] ?? '');
                    $solicitanteEmailLista = $chamado['solicitante_email'] ?: ($chamado['email'] ?? '');
                    $linhaSolicitanteNome = $linhaRestrita ? 'Chamado sigiloso' : $solicitanteNomeLista;
                    $linhaSolicitanteEmail = $linhaRestrita ? 'Acesso restrito' : $solicitanteEmailLista;
                    $linhaAssunto = $linhaRestrita ? 'Conteúdo restrito' : (string)($chamado['assunto'] ?? '');
                    $linhaTipo = $linhaRestrita ? 'Sigiloso' : (string)($chamado['tipo_solicitacao'] ?? '');
                    $linhaMotivo = $linhaRestrita ? '' : (string)($chamado['motivo'] ?? '');
                    $linhaQuem = $linhaRestrita ? '' : (string)($chamado['quem'] ?? '');
                    $linhaDescricao = $linhaRestrita ? '' : (string)($chamado['descricao'] ?? '');
                    if ($linhaRestrita) {
                        $avatar = 'includes/logos/profile-img.png';
                    }
                    $slaHours = sla_resolve_hours($chamado, $slaRulesMap);
					//$chamado['email'] = htmlspecialchars($solicitanteEmailLista, ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="ticket-row<?= $isSigiloso ? ' ticket-row-confidential' : '' ?><?= $linhaRestrita ? ' ticket-row-restricted' : '' ?>"
                         data-ticket-id="<?= $ticketId ?>"
                         data-confidential="<?= $isSigiloso ? '1' : '0' ?>"
                         data-restricted="<?= $linhaRestrita ? '1' : '0' ?>"
                         data-tipo="<?= htmlspecialchars($linhaTipo, ENT_QUOTES, 'UTF-8') ?>"
                         data-status="<?= htmlspecialchars($chamado['status'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                         data-urgencia="<?= htmlspecialchars($chamado['urgencia'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                         data-motivo="<?= htmlspecialchars($linhaMotivo, ENT_QUOTES, 'UTF-8') ?>"
                         data-afetado="<?= htmlspecialchars($linhaQuem, ENT_QUOTES, 'UTF-8') ?>"
                         data-assunto="<?= htmlspecialchars($linhaAssunto, ENT_QUOTES, 'UTF-8') ?>"
                         data-descricao="<?= htmlspecialchars($linhaDescricao, ENT_QUOTES, 'UTF-8') ?>"
                         data-solicitante="<?= htmlspecialchars($linhaSolicitanteNome, ENT_QUOTES, 'UTF-8') ?>"
                         data-email="<?= htmlspecialchars($linhaSolicitanteEmail, ENT_QUOTES, 'UTF-8') ?>">

                        <span class="ticket-checkbox-cell" style="flex: 0 0 32px; margin-left: 8px;">
                            <input type="checkbox" class="ticket-checkbox" />
                        </span>

                        <span class="ticket-user-cell">
                            <img src="<?= $avatar ?>" class="avatar" alt="Avatar">
                            <div class="user-info">
                                <strong>
                                    <?php if ($isSigiloso): ?>
                                        <span class="material-symbols-outlined confidential-inline-icon" aria-hidden="true">lock</span>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($linhaSolicitanteNome, ENT_QUOTES, 'UTF-8') ?>
                                </strong>
                                <span class="user-email"><?= htmlspecialchars($linhaSolicitanteEmail, ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        </span>

                        <span class="ticket-title-cell">
                            <span class="ticket-assunto"><?= htmlspecialchars($linhaAssunto, ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="ticket-meta-info">
                                <?php if ($linhaTipo !== ''): ?>
                                    <span class="ticket-meta-tipo"><?= htmlspecialchars($linhaTipo, ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                                <?php
                                $dtCriacao = $chamado['data_criacao'] ?? '';
                                if ($dtCriacao):
                                    $dtFormatada = (new DateTime($dtCriacao))->format('d/m/Y H:i');
                                ?>
                                    <span class="ticket-meta-data"><?= $dtFormatada ?></span>
                                <?php endif; ?>
                                <?php
                                $metaStatus = strtolower(trim((string)($chamado['status'] ?? '')));
                                $metaAtendente = trim((string)($chamado['atendente_nome'] ?? ''));
                                if ($metaStatus !== 'aberto' && $metaAtendente !== ''):
                                ?>
                                    <span class="ticket-meta-atendente">
                                        <span class="material-symbols-outlined" style="font-size:11px;vertical-align:middle;">person_check</span>
                                        <?= htmlspecialchars($metaAtendente, ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                <?php endif; ?>
                            </span>
                        </span>

                        <span class="ticket-importance-cell">
                            <span class="ticket-priority priority-<?= htmlspecialchars($urgClass, ENT_QUOTES, 'UTF-8') ?>">
                                <?= strtoupper((string)($chamado['urgencia'] ?? 'NORMAL')) ?>
                            </span>
                        </span>

                        <span class="ticket-status-cell status-col">
                            <span class="ticket-status status-<?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>">
                                <?= strtoupper((string)($chamado['status'] ?? 'ABERTO')) ?>
                            </span>
                        </span>

                        <span class="ticket-changed-cell"
                            data-id="<?= $ticketId ?>"
                            data-criacao="<?= htmlspecialchars($chamado['data_criacao'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            data-sla-hours="<?= (int)$slaHours ?>"
                            data-status="<?= htmlspecialchars(strtolower((string)($chamado['status'] ?? 'aberto')), ENT_QUOTES, 'UTF-8') ?>">
                            <div class="ticket-sla-card" id="timer-card-<?= $ticketId ?>">
                                <div class="ticket-sla-topline">
                                    <span class="material-symbols-outlined ticket-sla-icon" id="timer-icon-<?= $ticketId ?>">schedule</span>
                                    <span class="ticket-sla-label" id="timer-label-<?= $ticketId ?>">SLA</span>
                                </div>
                                <strong class="ticket-sla-time" id="timer-text-<?= $ticketId ?>">Calculando</strong>
                                <div class="ticket-sla-progress" aria-hidden="true">
                                    <span id="timer-progress-<?= $ticketId ?>"></span>
                                </div>
                                <span class="ticket-sla-date" id="timer-date-<?= $ticketId ?>"></span>
                            </div>
                        </span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

    <?php if ($totalPages > 1 || $totalChamados > 20): ?>
    <?php
        // Monta URL base preservando parâmetros existentes (exceto page e per_page)
        $queryParams = $_GET;
        unset($queryParams['page'], $queryParams['per_page']);
        $queryBase = count($queryParams) ? '?' . http_build_query($queryParams) . '&per_page=' . $perPage . '&page=' : '?per_page=' . $perPage . '&page=';
        $queryPerPage = count($queryParams) ? '?' . http_build_query($queryParams) . '&per_page=' : '?per_page=';
        $windowStart = max(1, $page - 2);
        $windowEnd   = min($totalPages, $page + 2);
    ?>
    <nav class="ch-pagination" aria-label="Paginação de chamados">
        <span class="ch-pagination-info">
            <?= number_format($totalChamados) ?> chamados &mdash;
            <?php if ($perPage === 0): ?>
                todos exibidos
            <?php else: ?>
                página <?= $page ?> de <?= $totalPages ?>
            <?php endif; ?>
        </span>
        <div class="ch-perpage">
            <label for="chPerPage">Itens por página:</label>
            <select id="chPerPage" class="ch-perpage-select" onchange="window.location.href='<?= htmlspecialchars($queryPerPage, ENT_QUOTES, 'UTF-8') ?>'+this.value+'&page=1'">
                <?php foreach ([20 => '20', 40 => '40', 50 => '50', 0 => 'Todos'] as $val => $label): ?>
                    <option value="<?= $val ?>" <?= $perPage === $val ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="ch-pagination-controls">
            <?php if ($page > 1): ?>
                <a href="<?= $queryBase ?>1" class="ch-page-btn ch-page-edge" title="Primeira página" aria-label="Primeira">
                    <span class="material-symbols-outlined">first_page</span>
                </a>
                <a href="<?= $queryBase ?><?= $page - 1 ?>" class="ch-page-btn" aria-label="Página anterior">
                    <span class="material-symbols-outlined">chevron_left</span>
                </a>
            <?php endif; ?>

            <?php if ($windowStart > 1): ?>
                <span class="ch-page-ellipsis">&hellip;</span>
            <?php endif; ?>

            <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
                <?php if ($p === $page): ?>
                    <span class="ch-page-btn ch-page-current" aria-current="page"><?= $p ?></span>
                <?php else: ?>
                    <a href="<?= $queryBase ?><?= $p ?>" class="ch-page-btn"><?= $p ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($windowEnd < $totalPages): ?>
                <span class="ch-page-ellipsis">&hellip;</span>
            <?php endif; ?>

            <?php if ($page < $totalPages): ?>
                <a href="<?= $queryBase ?><?= $page + 1 ?>" class="ch-page-btn" aria-label="Próxima página">
                    <span class="material-symbols-outlined">chevron_right</span>
                </a>
                <a href="<?= $queryBase ?><?= $totalPages ?>" class="ch-page-btn ch-page-edge" title="Última página" aria-label="Última">
                    <span class="material-symbols-outlined">last_page</span>
                </a>
            <?php endif; ?>
        </div>
    </nav>
    <?php endif; ?>
    </div>

    <?php foreach ($chamados as $chamado): ?>
        <?php
        $ticketId = (int)($chamado['id'] ?? 0);
        $isSigiloso = ConfidentialTickets::isTicketConfidential($chamado);
        $podeVerSigiloso = ConfidentialTickets::currentUserCanViewTicket($conn, $chamado);
        $detalheRestrito = $isSigiloso && !$podeVerSigiloso;
        $podeGerenciarChamado = $canManageTickets && (!$isSigiloso || ConfidentialTickets::currentUserCanHandleTicket($conn, $chamado));
        $avatar = (!empty($chamado['solicitante_foto']))
            ? htmlspecialchars($chamado['solicitante_foto'], ENT_QUOTES, 'UTF-8')
            : 'includes/logos/profile-img.png';

        $chamadoAtualizacoes = $atualizacoesPorChamado[$ticketId] ?? [];

        $atendenteId = (int)($chamado['atendente_id'] ?? 0);
        $atendenteNome  = $chamado['atendente_nome'] ?? '';
        $atendenteEmail = $chamado['atendente_email'] ?? '';
        $atendenteFoto  = $chamado['atendente_foto'] ?? 'includes/logos/profile-img.png';
        $atendenteFoto  = !empty($atendenteFoto)
            ? htmlspecialchars($atendenteFoto, ENT_QUOTES, 'UTF-8')
            : 'includes/logos/profile-img.png';

        $badgeUrg = badgeUrgenciaClasse($chamado['urgencia'] ?? '');
        $anexoChamado = !empty($chamado['anexo']) ? (string)$chamado['anexo'] : '';

        $solicitanteNomeDetalhe = $chamado['solicitante_nome'] ?: ($chamado['solicitante'] ?? 'Usuário');
        $solicitanteEmailDetalhe = $chamado['solicitante_email'] ?: ($chamado['email'] ?? '');

        if ($detalheRestrito): ?>
        <div class="card-detalhes-chamado detalhe-confidencial-restrito" id="detalhe-ticket-<?= $ticketId ?>" style="display:none;">
            <div class="page-header" style="margin-bottom:18px;">
                <div class="page-header-content">
                    <h1>Chamado #<?= (int)$ticketId ?> — Restrito</h1>
                    <p class="page-header-subtitle">Conteúdo sigiloso, acesso bloqueado</p>
                </div>
                <div class="page-header-actions">
                    <button type="button" class="page-header-back-btn" onclick="fecharDetalhes(<?= $ticketId ?>)">
                        <span class="material-icons">arrow_back</span>
                        Voltar
                    </button>
                </div>
            </div>

            <div class="confidential-blocked-card">
                <span class="material-symbols-outlined">lock</span>
                <div>
                    <h2>Chamado sigiloso</h2>
                    <p>Este chamado existe na fila, mas o conteúdo e a tratativa são restritos à equipe autorizada.</p>
                    <small>Permissão necessária no grupo do usuário: CS.</small>
                </div>
            </div>
        </div>
        <?php continue; endif;

        $formAnswers = [];
        if (!empty($chamado['form_answers_json'])) {
            $decodedAnswers = json_decode((string)$chamado['form_answers_json'], true);
            if (is_array($decodedAnswers)) {
                $formAnswers = $decodedAnswers;
            }
        }

        if (!empty($dynamicAnswersPorChamado[$ticketId])) {
            $formAnswers = array_merge($formAnswers, $dynamicAnswersPorChamado[$ticketId]);
        }

        $dynamicFieldsAtivos = $dynamicFieldsPorChamado[$ticketId] ?? [];
        $fieldLabels = [];
        $answersByFieldId = [];
        $answersWithoutField = [];

        foreach ($dynamicFieldsAtivos as $fieldDefinition) {
            $fieldDefinitionId = (int)($fieldDefinition['id'] ?? 0);
            if ($fieldDefinitionId > 0) {
                $fieldLabels[$fieldDefinitionId] = (string)($fieldDefinition['label'] ?? $fieldDefinition['field_key'] ?? 'Campo');
            }
        }

        foreach ($formAnswers as $answerRow) {
            $answerFieldId = (int)($answerRow['field_id'] ?? 0);
            if ($answerFieldId > 0) {
                $answersByFieldId[$answerFieldId] = $answerRow;
            } else {
                $answersWithoutField[] = $answerRow;
            }
        }

        $normalizedFormAnswers = [];
        $gridFieldTypes = ['user_period_grid', 'asset_network_grid'];

        foreach ($dynamicFieldsAtivos as $fieldDefinition) {
            $fieldDefinitionId = (int)($fieldDefinition['id'] ?? 0);
            if ($fieldDefinitionId <= 0) {
                continue;
            }

            $fieldType = (string)($fieldDefinition['field_type'] ?? '');
            if (in_array($fieldType, $gridFieldTypes, true)) {
                continue;
            }

            $answerRow = $answersByFieldId[$fieldDefinitionId] ?? [];
            $normalizedFormAnswers[] = [
                'field_id' => $fieldDefinitionId,
                'label' => (string)($fieldDefinition['label'] ?? $fieldDefinition['field_key'] ?? 'Campo'),
                'answer' => (string)($answerRow['answer'] ?? $answerRow['value_text'] ?? ''),
                'field_type' => $fieldType,
                'is_required' => (int)($fieldDefinition['is_required'] ?? 0),
            ];
        }

        foreach ($answersWithoutField as $answerRow) {
            $normalizedFormAnswers[] = $answerRow;
        }

        foreach ($answersByFieldId as $answerFieldId => $answerRow) {
            if (!isset($fieldLabels[(int)$answerFieldId])) {
                $normalizedFormAnswers[] = $answerRow;
            }
        }

        $formAnswers = $normalizedFormAnswers;
        ?>
        <div class="card-detalhes-chamado" id="detalhe-ticket-<?= $ticketId ?>" style="display:none;">
            <div class="page-header" style="margin-bottom:18px;">
                <div class="page-header-content">
                    <h1>Detalhes da Solicitação</h1>
                    <p class="page-header-subtitle">Chamado #<?= (int)$ticketId ?></p>
                </div>
                <div class="page-header-actions">
                    <button type="button" class="page-header-back-btn" onclick="fecharDetalhes(<?= $ticketId ?>)">
                        <span class="material-icons">arrow_back</span>
                        Voltar
                    </button>
                </div>
            </div>

            <div class="topo-detalhe-chamado">
                <div class="card-usuario">
                    <img src="<?= $avatar ?>" class="avatar-grande" alt="Foto do usuário">

                    <div class="usuario-info">
                        <strong><?= htmlspecialchars($solicitanteNomeDetalhe, ENT_QUOTES, 'UTF-8') ?></strong>
                        <span><?= htmlspecialchars($solicitanteEmailDetalhe, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>

                <div class="card-acao" id="assumir-container-<?= $ticketId ?>">
                    <?php if ($atendenteId > 0): ?>
                        <div class="card-atendente" id="responsavel-box-<?= $ticketId ?>">
                            <img src="<?= $atendenteFoto ?>" class="avatar-grande" alt="Foto do atendente">
                            <div class="usuario-info">
                                <strong><?= htmlspecialchars($atendenteNome ?: 'Atendente', ENT_QUOTES, 'UTF-8') ?></strong>
                                <span><?= htmlspecialchars($atendenteEmail, ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        </div>
                    <?php else: ?>
                        <?php if ($podeGerenciarChamado): ?>
                        <div class="btn-assumir-chamado"
                             data-chamado-id="<?= $ticketId ?>"
                             data-ticket-id="<?= $ticketId ?>">
                            <span class="material-symbols-outlined">support_agent</span>
                            <div>
                                <strong>Assumir Chamado</strong>
                                <span>Clique para assumir</span>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="labels-linha">
                <span>
                    <strong>Data de abertura:</strong>
                    <span class="detalheDataAbertura">
                        <?= !empty($chamado['data_criacao']) ? htmlspecialchars(date('d/m/Y H:i', strtotime((string)$chamado['data_criacao'])), ENT_QUOTES, 'UTF-8') : 'Não informada' ?>
                    </span>
                </span>

                <span>
                    <strong>Tipo:</strong>
                    <span class="detalheTipo">
                        <?= htmlspecialchars($chamado['tipo_solicitacao'] ?? 'TIPO NÃO ENCONTRADO', ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </span>

                <span>
                <span style="position:relative;">
                    <strong>Status:</strong>
                    <span class="detalheStatus status-badge status-<?= htmlspecialchars(str_replace(' ', '-', strtolower((string)($chamado['status'] ?? 'aberto'))), ENT_QUOTES, 'UTF-8') ?>"
                        id="detalheStatus-<?= $ticketId ?>"
                        data-admin="<?= $podeGerenciarChamado ? '1' : '0' ?>"
                        <?= $podeGerenciarChamado ? 'onclick="abrirMenuStatus(' . $ticketId . ')"' : '' ?>>
                        <?= strtoupper((string)($chamado['status'] ?? 'ABERTO')) ?><?= $podeGerenciarChamado ? ' ▼' : '' ?>
                    </span>
                    <?php if (strtoupper((string)($chamado['status'] ?? '')) === 'AGENDADO' && !empty($chamado['data_agendamento'])): ?>
                        <small class="scheduled-ticket-date">
                            <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string)$chamado['data_agendamento'])), ENT_QUOTES, 'UTF-8') ?>
                        </small>
                    <?php endif; ?>

                    <?php if ($podeGerenciarChamado): ?>
                        <div class="submenu-status" id="submenu-status-<?= $ticketId ?>">
                            <div class="menu-status-item status-aberto" onclick="mudarStatus('aberto', <?= $ticketId ?>)">ABERTO</div>
                            <div class="menu-status-item status-atendimento" onclick="mudarStatus('atendimento', <?= $ticketId ?>)">EM ATENDIMENTO</div>
                            <div class="menu-status-item status-aguardando" onclick="mudarStatus('aguardando', <?= $ticketId ?>)">AGUARDANDO</div>
                            <div class="menu-status-item status-agendado" onclick="abrirReagendamento(<?= $ticketId ?>)">AGENDADO</div>							
                            <div class="menu-status-item status-fechado" onclick="confirmarFechamento(<?= $ticketId ?>, <?= $atendenteId ?>)">FECHADO</div>
                        </div>
                    <?php endif; ?>
                </span>

                <span style="position:relative;">
                    <strong>Urgência:</strong>
                    <span class="badge-urgencia detalheUrgencia <?= htmlspecialchars($badgeUrg, ENT_QUOTES, 'UTF-8') ?>"
                        id="detalheUrgencia-<?= $ticketId ?>"
                        data-admin="<?= $podeGerenciarChamado ? '1' : '0' ?>"
                        <?= $podeGerenciarChamado ? 'onclick="abrirMenuUrgencia(' . $ticketId . ')"' : '' ?>>
                        <?= htmlspecialchars($chamado['urgencia'] ?? '', ENT_QUOTES, 'UTF-8') ?><?= $podeGerenciarChamado ? ' ▼' : '' ?>
                    </span>

                    <?php if ($podeGerenciarChamado): ?>
                        <div class="submenu-urgencia" id="submenu-urgencia-<?= $ticketId ?>">
                            <div class="menu-urgencia-item urgencia-baixa" onclick="mudarUrgencia('baixa', <?= $ticketId ?>)">BAIXA</div>
                            <div class="menu-urgencia-item urgencia-media" onclick="mudarUrgencia('media', <?= $ticketId ?>)">MÉDIA</div>
                            <div class="menu-urgencia-item urgencia-alta" onclick="mudarUrgencia('alta', <?= $ticketId ?>)">ALTA</div>
                        </div>
                    <?php endif; ?>
                </span>
                <span>
                    <strong>Assunto:</strong>
                    <span class="detalheAssunto"><?= htmlspecialchars($chamado['assunto'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                </span>
            </div>

            <div class="form-dupla">
                <div class="form-linha">
                    <label>Motivo da Solicitação:</label>
                    <select disabled>
                        <option><?= htmlspecialchars($chamado['motivo'] ?? '', ENT_QUOTES, 'UTF-8') ?></option>
                    </select>
                </div>

                <div class="form-linha">
                    <label>Quem está sendo afetado?</label>
                    <select disabled>
                        <option><?= htmlspecialchars($chamado['quem'] ?? '', ENT_QUOTES, 'UTF-8') ?></option>
                    </select>
                </div>
            </div>

            <div class="form-chat">
                <label style="margin-bottom:8px;font-weight:600;font-size:1.07em;display:block;">Descrição/chat do chamado:</label>

                <div class="historico-chat" id="chat-historico-<?= $ticketId ?>" style="background:#f7f8fa;border-radius:10px;padding:18px;margin-bottom:14px;border:1px solid #e4e6ed;">
                    <?php
                    $temDescricao = !empty($chamado['descricao']);
                    $temAtualizacoes = !empty($chamadoAtualizacoes);
                    $temAnexo = !empty($anexoChamado);

                    $temGridUsuariosPeriodo = !empty($dynamicGridRowsPorChamado[$ticketId]);
                    $temGridEquipamentoRede = !empty($dynamicAssetGridRowsPorChamado[$ticketId]);
                    $temCamposFormulario    = !empty($dynamicFieldsPorChamado[$ticketId]);

                    if ($temDescricao || $temAnexo || !empty($formAnswers) || $temCamposFormulario || $temGridUsuariosPeriodo || $temGridEquipamentoRede) {
                        echo '<div class="chat-msg chat-msg-inicial">';
                        echo '<strong style="color:var(--custom-primary-text,#7c4a01)">' . htmlspecialchars($solicitanteNomeDetalhe, ENT_QUOTES, 'UTF-8') . '</strong> ';
                        echo '<span style="color:#888; font-size:0.93em;">(descrição inicial)</span>';

                        if (!empty($formAnswers) || $temCamposFormulario || $temGridUsuariosPeriodo || $temGridEquipamentoRede) {
                            echo '<div style="margin-top:12px;padding:14px;border-radius:12px;background:var(--custom-primary-soft,#f8fafc);border:1px solid var(--custom-primary-border,#dbeafe);">';
                            echo '<div style="font-weight:700;margin-bottom:12px;color:var(--custom-primary-text,#1e40af);display:flex;align-items:center;gap:8px;">';
                            echo '<span class="material-symbols-outlined" style="font-size:20px;">description</span>';
                            echo 'Respostas do formulário';
                            echo '</div>';

                            $renderedGridFieldIds = [];

                            foreach ($formAnswers as $r) {
                                $fieldId = (int)($r['field_id'] ?? 0);
                                $label = trim((string)($r['label'] ?? ($fieldLabels[$fieldId] ?? 'Pergunta')));
                                $valor = trim((string)($r['answer'] ?? ''));

                                if ($valor === '') {
                                    $valor = '—';
                                }

                                echo '<div style="margin-bottom:10px;padding:12px 14px;background:#fff;border:1px solid #e5e7eb;border-radius:10px;">';
                                echo '<div style="font-size:13px;font-weight:700;color:#334155;margin-bottom:6px;">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</div>';
                                echo '<div class="dynamic-answer-value">' . nl2br(htmlspecialchars($valor, ENT_QUOTES, 'UTF-8')) . '</div>';
                                echo '</div>';

                                if (!empty($dynamicGridRowsPorChamado[$ticketId][$fieldId])) {
                                    $renderedGridFieldIds['period_' . $fieldId] = true;
                                    echo '<div class="dynamic-grid-detail-table" style="margin:-4px 0 14px;overflow-x:auto;border:1px solid var(--custom-primary-border,#dbeafe);border-radius:12px;background:#fff;">';
                                    echo '<table style="width:100%;min-width:1020px;border-collapse:collapse;font-size:13px;">';
                                    echo '<thead><tr style="background:var(--custom-primary-soft,#eef6ff);color:var(--custom-primary-text,#1e40af);text-align:left;">';
                                    echo '<th style="padding:10px;">Usuário acesso</th>';
                                    echo '<th style="padding:10px;">E-mail</th>';
                                    echo '<th style="padding:10px;">Nome</th>';
                                    echo '<th style="padding:10px;">Tipo</th>';
                                    echo '<th style="padding:10px;">Início</th>';
                                    echo '<th style="padding:10px;">Dias</th>';
                                    echo '<th style="padding:10px;">Final</th>';
                                    echo '<th style="padding:10px;">Setor</th>';
                                    echo '<th style="padding:10px;">Observação</th>';
                                    echo '</tr></thead><tbody>';
                                    foreach ($dynamicGridRowsPorChamado[$ticketId][$fieldId] as $gridRow) {
                                        $dataInicioGrid = !empty($gridRow['data_inicio']) ? date('d/m/Y', strtotime((string)$gridRow['data_inicio'])) : '-';
                                        $dataFinalGrid = !empty($gridRow['data_final']) ? date('d/m/Y', strtotime((string)$gridRow['data_final'])) : '-';
                                        echo '<tr style="border-top:1px solid #e5e7eb;">';
                                        echo '<td style="padding:10px;font-weight:800;color:#0f172a;">' . htmlspecialchars((string)$gridRow['usuario_acesso'], ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['usuario_email'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)$gridRow['usuario_nome'], ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)$gridRow['tipo_registro'], ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars($dataInicioGrid, ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)$gridRow['quantidade_dias'], ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars($dataFinalGrid, ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['usuario_setor'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['observacao'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '</tr>';
                                    }
                                    echo '</tbody></table></div>';
                                }

                                if (!empty($dynamicAssetGridRowsPorChamado[$ticketId][$fieldId])) {
                                    $renderedGridFieldIds['asset_' . $fieldId] = true;
                                    echo '<div class="dynamic-grid-detail-table" style="margin:-4px 0 14px;overflow-x:auto;border:1px solid var(--custom-primary-border,#dbeafe);border-radius:12px;background:#fff;">';
                                    echo '<table style="width:100%;min-width:1180px;border-collapse:collapse;font-size:13px;">';
                                    echo '<thead><tr style="background:var(--custom-primary-soft,#eef6ff);color:var(--custom-primary-text,#1e40af);text-align:left;">';
                                    echo '<th style="padding:10px;">Nome</th>';
                                    echo '<th style="padding:10px;">Acesso</th>';
                                    echo '<th style="padding:10px;">E-mail</th>';
                                    echo '<th style="padding:10px;">Patrimônio</th>';
                                    echo '<th style="padding:10px;">MAC</th>';
                                    echo '<th style="padding:10px;">Origem</th>';
                                    echo '<th style="padding:10px;">Ponto origem</th>';
                                    echo '<th style="padding:10px;">Destino</th>';
                                    echo '<th style="padding:10px;">Ponto destino</th>';
                                    echo '<th style="padding:10px;">Telefone</th>';
                                    echo '</tr></thead><tbody>';
                                    foreach ($dynamicAssetGridRowsPorChamado[$ticketId][$fieldId] as $gridRow) {
                                        echo '<tr style="border-top:1px solid #e5e7eb;">';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)$gridRow['usuario_nome'], ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;font-weight:800;color:#0f172a;">' . htmlspecialchars((string)$gridRow['usuario_acesso'], ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['usuario_email'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;font-weight:800;color:#0f172a;">' . htmlspecialchars((string)$gridRow['patrimonio'], ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['mac_address'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)$gridRow['estacao_origem'], ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['ponto_rede_origem'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)$gridRow['estacao_destino'], ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['ponto_rede_destino'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['telefone'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                        echo '</tr>';
                                    }
                                    echo '</tbody></table></div>';
                                }
                            }

                            foreach ($dynamicGridRowsPorChamado[$ticketId] ?? [] as $fieldId => $periodGridRows) {
                                if (isset($renderedGridFieldIds['period_' . (int)$fieldId]) || empty($periodGridRows)) {
                                    continue;
                                }

                                echo '<div style="margin-bottom:10px;padding:12px 14px;background:#fff;border:1px solid #e5e7eb;border-radius:10px;">';
                                $gridLabel = $fieldLabels[(int)$fieldId] ?? 'Grid de usuários/período';
                                echo '<div style="font-size:13px;font-weight:700;color:#334155;margin-bottom:6px;">' . htmlspecialchars((string)$gridLabel, ENT_QUOTES, 'UTF-8') . '</div>';
                                echo '<div style="font-size:14px;color:#111827;line-height:1.5;">' . count($periodGridRows) . ' registro(s)</div>';
                                echo '</div>';
                                echo '<div class="dynamic-grid-detail-table" style="margin:-4px 0 14px;overflow-x:auto;border:1px solid var(--custom-primary-border,#dbeafe);border-radius:12px;background:#fff;">';
                                echo '<table style="width:100%;min-width:1020px;border-collapse:collapse;font-size:13px;">';
                                echo '<thead><tr style="background:var(--custom-primary-soft,#eef6ff);color:var(--custom-primary-text,#1e40af);text-align:left;">';
                                echo '<th style="padding:10px;">Usuário acesso</th>';
                                echo '<th style="padding:10px;">E-mail</th>';
                                echo '<th style="padding:10px;">Nome</th>';
                                echo '<th style="padding:10px;">Tipo</th>';
                                echo '<th style="padding:10px;">Início</th>';
                                echo '<th style="padding:10px;">Dias</th>';
                                echo '<th style="padding:10px;">Final</th>';
                                echo '<th style="padding:10px;">Setor</th>';
                                echo '<th style="padding:10px;">Observação</th>';
                                echo '</tr></thead><tbody>';
                                foreach ($periodGridRows as $gridRow) {
                                    $dataInicioGrid = !empty($gridRow['data_inicio']) ? date('d/m/Y', strtotime((string)$gridRow['data_inicio'])) : '-';
                                    $dataFinalGrid = !empty($gridRow['data_final']) ? date('d/m/Y', strtotime((string)$gridRow['data_final'])) : '-';
                                    echo '<tr style="border-top:1px solid #e5e7eb;">';
                                    echo '<td style="padding:10px;font-weight:800;color:#0f172a;">' . htmlspecialchars((string)$gridRow['usuario_acesso'], ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['usuario_email'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)$gridRow['usuario_nome'], ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)$gridRow['tipo_registro'], ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars($dataInicioGrid, ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)$gridRow['quantidade_dias'], ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars($dataFinalGrid, ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['usuario_setor'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['observacao'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '</tr>';
                                }
                                echo '</tbody></table></div>';
                            }

                            foreach ($dynamicAssetGridRowsPorChamado[$ticketId] ?? [] as $fieldId => $assetGridRows) {
                                if (isset($renderedGridFieldIds['asset_' . (int)$fieldId]) || empty($assetGridRows)) {
                                    continue;
                                }

                                echo '<div style="margin-bottom:10px;padding:12px 14px;background:#fff;border:1px solid #e5e7eb;border-radius:10px;">';
                                $gridLabel = $fieldLabels[(int)$fieldId] ?? 'Grid de usuários/equipamento/rede';
                                echo '<div style="font-size:13px;font-weight:700;color:#334155;margin-bottom:6px;">' . htmlspecialchars((string)$gridLabel, ENT_QUOTES, 'UTF-8') . '</div>';
                                echo '<div style="font-size:14px;color:#111827;line-height:1.5;">' . count($assetGridRows) . ' registro(s)</div>';
                                echo '</div>';
                                echo '<div class="dynamic-grid-detail-table" style="margin:-4px 0 14px;overflow-x:auto;border:1px solid var(--custom-primary-border,#dbeafe);border-radius:12px;background:#fff;">';
                                echo '<table style="width:100%;min-width:1180px;border-collapse:collapse;font-size:13px;">';
                                echo '<thead><tr style="background:var(--custom-primary-soft,#eef6ff);color:var(--custom-primary-text,#1e40af);text-align:left;">';
                                echo '<th style="padding:10px;">Nome</th>';
                                echo '<th style="padding:10px;">Acesso</th>';
                                echo '<th style="padding:10px;">E-mail</th>';
                                echo '<th style="padding:10px;">Patrimônio</th>';
                                echo '<th style="padding:10px;">MAC</th>';
                                echo '<th style="padding:10px;">Origem</th>';
                                echo '<th style="padding:10px;">Ponto origem</th>';
                                echo '<th style="padding:10px;">Destino</th>';
                                echo '<th style="padding:10px;">Ponto destino</th>';
                                echo '<th style="padding:10px;">Telefone</th>';
                                echo '</tr></thead><tbody>';
                                foreach ($assetGridRows as $gridRow) {
                                    echo '<tr style="border-top:1px solid #e5e7eb;">';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)$gridRow['usuario_nome'], ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;font-weight:800;color:#0f172a;">' . htmlspecialchars((string)$gridRow['usuario_acesso'], ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['usuario_email'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;font-weight:800;color:#0f172a;">' . htmlspecialchars((string)$gridRow['patrimonio'], ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['mac_address'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)$gridRow['estacao_origem'], ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['ponto_rede_origem'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)$gridRow['estacao_destino'], ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['ponto_rede_destino'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '<td style="padding:10px;color:#111827;">' . htmlspecialchars((string)($gridRow['telefone'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                                    echo '</tr>';
                                }
                                echo '</tbody></table></div>';
                            }

                            echo '</div>';
                            } elseif ($temDescricao) {
                                $descricaoBruta = trim((string)$chamado['descricao']);
                                echo '<div class="ticket-description-text">' . htmlspecialchars($descricaoBruta, ENT_QUOTES, 'UTF-8') . '</div>';
                            }

                        if ($temAnexo) {
                            echo '<div style="margin-top:12px;">';
                            echo '<div style="font-weight:600; margin-bottom:6px;">Anexo:</div>';
                            renderAnexoChamado($anexoChamado, 'Anexo do chamado');
                            echo '</div>';
                        }

                        echo '</div>';
                    }

                    if ($temAtualizacoes) {
                        foreach ($chamadoAtualizacoes as $atualizacao) {
                            $autor = htmlspecialchars($atualizacao['autor'] ?? '', ENT_QUOTES, 'UTF-8');
                            $isUser = ($userSessionName && $autor === $userSessionName);
                            $msgClass = $isUser ? 'chat-msg chat-msg-direita' : 'chat-msg chat-msg-esquerda';
                            $anexoAtualizacao = !empty($atualizacao['anexo']) ? (string)$atualizacao['anexo'] : '';

                            echo '<div class="' . $msgClass . '">';
                            echo '<strong>' . ($isUser ? 'Você' : $autor) . '</strong> ';
                            echo '<span style="color:#888; font-size:0.93em; float:right;">' . htmlspecialchars($atualizacao['data'] ?? '', ENT_QUOTES, 'UTF-8') . '</span>';

                            if (!empty($atualizacao['mensagem'])) {
                                echo '<div style="margin-top:5px;">' . nl2br(e($atualizacao['mensagem'])) . '</div>';
                            }

                            if (!empty($anexoAtualizacao)) {
                                echo '<div style="margin-top:10px;">';
                                renderAnexoChamado($anexoAtualizacao, 'Anexo da atualização');
                                echo '</div>';
                            }

                            echo '</div>';
                        }
                    }

                    if (!$temDescricao && !$temAtualizacoes && !$temAnexo && empty($formAnswers)) {
                        echo '<p style="color:#777; font-size:1.03em; text-align:center;">Nenhuma mensagem ainda.</p>';
                    }
                    ?>
                </div>

                <form method="post" enctype="multipart/form-data" class="form-chat-atualizacao" data-ticket="<?= $ticketId ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="chamado_id" value="<?= $ticketId ?>">
					
					<input type="hidden" name="data_reagendamento" id="data-reagendamento-<?= $ticketId ?>">
					
                    <textarea name="mensagematualizacao" placeholder="Digite sua mensagem..."></textarea>

                    <div class="chat-upload-row">
                        <div class="chat-upload-left">
                                                        <label class="chat-file-label chat-dropzone" for="anexo-atualizacao-<?= $ticketId ?>" data-dropzone="anexo-atualizacao-<?= $ticketId ?>" tabindex="0">
                                <span class="material-symbols-outlined">upload_file</span>
                                <span class="chat-dropzone-text">
                                    <strong>Adicionar arquivo</strong>
                                    <small>Arraste aqui ou toque para selecionar</small>
                                </span>
                                <input type="file"
                                       id="anexo-atualizacao-<?= $ticketId ?>"
                                       name="anexo_atualizacao"
                                       accept=".pdf,.jpg,.jpeg,.png,.bmp,.webp,application/pdf,image/jpeg,image/png,image/bmp,image/webp"
                                       onchange="updateFileName(this, <?= $ticketId ?>)">
                            </label>
                            <span class="chat-file-name" id="chat-file-name-<?= $ticketId ?>">Nenhum arquivo selecionado</span>
                        </div>

						<!-- Reagendamento do chamado -->
						<?php if ($podeGerenciarChamado): ?>
							<div class="chat-upload-left">
								<label class="chat-file-label" onclick="abrirReagendamento(<?= $ticketId ?>)">
									<span class="material-symbols-outlined">event</span>Reagendar</label>
								<input type="datetime-local"
									id="reagendamento-input-<?= $ticketId ?>"
									style="display:none; margin-top:5px; padding:5px; font-size:12px; border:1px solid #ccc; border-radius:6px; width:100%;">
								<span class="chat-file-name" id="reagendamento-label-<?= $ticketId ?>">Não reagendado</span>
							</div>							
						<?php endif; ?>
						
						<!-- Incluir Email para envio -->
						<?php if ($podeGerenciarChamado): ?>
							<div class="chat-upload-left">
								<label class="chat-file-label" onclick="abrirInputEmail(<?= $ticketId ?>)">
									<span class="material-symbols-outlined">mail</span>Adicionar e-mail
								</label>
								<div id="email-box-<?= $ticketId ?>" style="display:none; margin-top:5px;">
									<input type="text"
										id="email-input-<?= $ticketId ?>"
										placeholder="Digite o e-mail e pressione Enter"
										style="padding:5px; font-size:12px; border:1px solid #ccc; border-radius:6px; width:100%;">
								</div>
								<input type="hidden"
									name="emails_adicionais"
									id="emails-adicionais-<?= $ticketId ?>"
									value="">
									<span class="chat-file-name" id="lista-emails-<?= $ticketId ?>">E-mail adicionado</span>
							</div>
						<?php endif; ?>

						<!-- Checkbox Enviar Email Solicitante -->
						<?php if ($podeGerenciarChamado): ?>
							<div class="chat-upload-left">
								<label style="display:flex; align-items:center; gap:6px; cursor:pointer; font-size:12px;">
									<input type="checkbox"
										name="enviar_solicitante"
										id="enviar-solicitante-<?= $ticketId ?>"
										value="1"
										style="cursor:pointer; font-size:12px; border:1px solid #ccc;">
										<span class="material-symbols-outlined" style="font-size:16px;">forward_to_inbox</span>
										E-mail solicitante
								</label>
							</div>						
						<?php endif; ?>
				
						<button type="submit">Enviar</button>

                    </div>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</main>


    <?php perf_inject_poll_js($conn, 'chamados'); ?>
    <script src="includes/js/chamados.js?v=<?= ver('includes/js/chamados.js') ?>"></script>


<div class="modal-overlay" id="modalAssumirOverlay" style="display:none;">
    <div class="modal-assumir">
        <button type="button" class="modal-close" id="modalAssumirClose" aria-label="Fechar">
            <span class="material-symbols-outlined">close</span>
        </button>

        <div class="modal-icon">
            <span class="material-symbols-outlined">support_agent</span>
        </div>

        <h3>Assumir chamado</h3>
        <p id="modalAssumirTexto">
            Deseja realmente assumir este chamado?
        </p>

        <div class="modal-actions">
            <button type="button" class="btn-modal-cancelar" id="modalAssumirCancelar">
                Cancelar
            </button>
            <button type="button" class="btn-modal-confirmar" id="modalAssumirConfirmar">
                Sim, assumir
            </button>
        </div>
    </div>
</div>

<div class="modal-overlay" id="modalFecharOverlay" style="display:none;">
    <div class="modal-assumir">
        <button type="button" class="modal-close" id="modalFecharClose" aria-label="Fechar">
            <span class="material-symbols-outlined">close</span>
        </button>

        <div class="modal-icon">
            <span class="material-symbols-outlined">task_alt</span>
        </div>

        <h3>Finalizar chamado</h3>
        <p id="modalFecharTexto">
            Tem certeza que deseja finalizar este chamado?
        </p>

        <div class="modal-actions">
            <button type="button" class="btn-modal-cancelar" id="modalFecharCancelar">
                Cancelar
            </button>
            <button type="button" class="btn-modal-confirmar" id="modalFecharConfirmar">
                Sim, finalizar
            </button>
        </div>
    </div>
</div>


    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>

</body>
</html>













