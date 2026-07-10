<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/environment.php';

$notificacoes = [];

try {
    $db = new Database();
    $conn = $db->getConnection();

    $userId = (int)($_SESSION['user_id'] ?? 0);
    $isAdmin = Permissions::canManageAdminArea();

    /* =========================================
       1. NOTIFICAÇÕES AUTOMÁTICAS DO SISTEMA
    ========================================= */
    $sql = "
        SELECT 
            id,
            ticket_id,
            title,
            message,
            type,
            is_read,
            created_at
        FROM notifications
        WHERE user_id = :user_id
          AND deleted_at IS NULL
        ORDER BY created_at DESC
        LIMIT 50
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute([
        ':user_id' => $userId
    ]);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        $tipo = 'Sistema';

        switch (strtolower((string)($row['type'] ?? ''))) {
            case 'ticket':
                $tipo = 'Chamado';
                break;
            case 'admin':
                $tipo = 'Usuário';
                break;
            case 'access':
                $tipo = 'Acesso';
                break;
        }

        $notificacoes[] = [
            'id' => (int)$row['id'],
            'source' => 'notification',
            'ticket_id' => $row['ticket_id'] ?? null,
            'tipo' => $tipo,
            'titulo' => $row['title'] ?? '',
            'mensagem' => $row['message'] ?? '',
            'data' => !empty($row['created_at']) ? date('d/m/Y H:i', strtotime($row['created_at'])) : '',
            'raw_created_at' => $row['created_at'] ?? null,
            'status' => !empty($row['is_read']) ? 'lida' : 'nao_lida',
            'prioridade' => 'media',
            'imagem' => ''
        ];
    }

    /* =========================================
       2. AVISOS DO ADMIN
    ========================================= */
    $sqlAnnouncements = "
        SELECT
            a.id,
            a.title,
            a.message,
            a.image,
            a.type,
            a.created_at,
            CASE 
                WHEN EXISTS (
                    SELECT 1
                    FROM admin_announcement_reads ar
                    WHERE ar.announcement_id = a.id
                      AND ar.user_id = :read_user
                ) THEN 1
                ELSE 0
            END AS is_read
        FROM admin_announcements a
        WHERE a.deleted_at IS NULL
          AND a.is_active = 1
          AND (
                a.target_type = 'all'
                OR (a.target_type = 'admins' AND :is_admin = 1)
                OR (a.target_type = 'user' AND a.target_user_id = :target_user)
          )
        ORDER BY a.created_at DESC
        LIMIT 50
    ";

    $stmt = $conn->prepare($sqlAnnouncements);
    $stmt->execute([
        ':read_user' => $userId,
        ':target_user' => $userId,
        ':is_admin' => $isAdmin ? 1 : 0
    ]);

    $rowsAnnouncements = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rowsAnnouncements as $row) {
        $tipo = 'Sistema';

        switch (strtolower((string)($row['type'] ?? ''))) {
            case 'ticket':
                $tipo = 'Chamado';
                break;
            case 'admin':
                $tipo = 'Usuário';
                break;
            case 'access':
                $tipo = 'Acesso';
                break;
        }

        $notificacoes[] = [
            'id' => (int)$row['id'],
            'source' => 'announcement',
            'ticket_id' => null,
            'tipo' => $tipo,
            'titulo' => $row['title'] ?? '',
            'mensagem' => $row['message'] ?? '',
            'data' => !empty($row['created_at']) ? date('d/m/Y H:i', strtotime($row['created_at'])) : '',
            'raw_created_at' => $row['created_at'] ?? null,
            'status' => !empty($row['is_read']) ? 'lida' : 'nao_lida',
            'prioridade' => 'media',
            'imagem' => $row['image'] ?? ''
        ];
    }

    /* =========================================
       3. ORDENAR POR DATA
    ========================================= */
    usort($notificacoes, function ($a, $b) {
        $timeA = strtotime((string)($a['raw_created_at'] ?? '0'));
        $timeB = strtotime((string)($b['raw_created_at'] ?? '0'));
        return $timeB <=> $timeA;
    });

} catch (Throwable $e) {
    error_log('[notify.php] Erro ao carregar notificações: ' . $e->getMessage());
    $notificacoes = [];
}

/* =========================================
   RESUMO
========================================= */
$total = count($notificacoes);
$naoLidas = count(array_filter($notificacoes, fn($n) => $n['status'] === 'nao_lida'));
$lidas = count(array_filter($notificacoes, fn($n) => $n['status'] === 'lida'));
$altaPrioridade = count(array_filter($notificacoes, fn($n) => $n['prioridade'] === 'alta'));

/* =========================================
   BADGES
========================================= */
function badgeTipo($tipo) {
    switch ($tipo) {
        case 'Chamado':
            return 'badge-tipo chamado';
        case 'Usuário':
            return 'badge-tipo usuario';
        case 'Acesso':
            return 'badge-tipo acesso';
        default:
            return 'badge-tipo sistema';
    }
}

function badgeStatus($status) {
    return $status === 'nao_lida'
        ? 'badge-status nao-lida'
        : 'badge-status lida';
}

function badgePrioridade($prioridade) {
    switch ($prioridade) {
        case 'alta':
            return 'badge-prioridade alta';
        case 'baixa':
            return 'badge-prioridade baixa';
        default:
            return 'badge-prioridade media';
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Notificações - GLPI</title>

    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-icons-local.css">
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>" />
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <?php if (defined('APP_ENV') && APP_ENV === 'local'): ?>
    <script src="includes/debug_console.php?page=notify.php&v=20260509_debug"></script>
    <?php endif; ?>
    <script>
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

    <?php require_once 'includes/components/sidebar.php'; ?>

    <main>
        <div class="page-content notifications-page">
            <div class="page-header">
                <div class="page-header-content">
                    <h1>Notificações</h1>
                    <p>Gerencie alertas, avisos e eventos do sistema</p>
                </div>
                <div class="page-header-actions">
                    <a href="home.php" class="btn-back">
                        <span class="material-icons">arrow_back</span>
                        Voltar
                    </a>
                </div>
            </div>

            <div class="notifications-toolbar">
                <div class="search-box">
                    <input type="text" placeholder="Pesquisar notificações...">
                </div>

                <div class="toolbar-actions">
                    <button class="btn btn-primary" type="button">
                        <span class="material-icons">search</span>
                        Buscar
                    </button>

                    <button class="btn btn-secondary" type="button">
                        <span class="material-icons">filter_list</span>
                        Filtrar
                    </button>

                    <button class="btn btn-success" type="button">
                        <span class="material-icons">done_all</span>
                        Marcar todas como lidas
                    </button>
                </div>
            </div>

            <div class="summary-grid">
                <div class="summary-card">
                    <div class="summary-icon blue">
                        <span class="material-icons">notifications</span>
                    </div>
                    <div class="summary-info">
                        <span class="summary-label">Total</span>
                        <strong><?= e($total) ?></strong>
                    </div>
                </div>

                <div class="summary-card">
                    <div class="summary-icon orange">
                        <span class="material-icons">mark_email_unread</span>
                    </div>
                    <div class="summary-info">
                        <span class="summary-label">Não lidas</span>
                        <strong><?= e($naoLidas) ?></strong>
                    </div>
                </div>

                <div class="summary-card">
                    <div class="summary-icon green">
                        <span class="material-icons">drafts</span>
                    </div>
                    <div class="summary-info">
                        <span class="summary-label">Lidas</span>
                        <strong><?= e($lidas) ?></strong>
                    </div>
                </div>

                <div class="summary-card">
                    <div class="summary-icon red">
                        <span class="material-icons">priority_high</span>
                    </div>
                    <div class="summary-info">
                        <span class="summary-label">Alta prioridade</span>
                        <strong><?= e($altaPrioridade) ?></strong>
                    </div>
                </div>
            </div>

            <div class="table-card">
                <div class="table-responsive">
                    <table class="notifications-table">
                        <thead>
                            <tr>
                                <th>Tipo</th>
                                <th>Título</th>
                                <th>Mensagem</th>
                                <th>Data</th>
                                <th>Status</th>
                                <th>Prioridade</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($notificacoes)): ?>
                                <?php foreach ($notificacoes as $notificacao): ?>
                                    <tr
                                        class="<?= $notificacao['status'] === 'nao_lida' ? 'row-unread' : '' ?>"
                                        data-id="<?= (int)$notificacao['id']; ?>"
                                        data-status="<?= htmlspecialchars($notificacao['status'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-source="<?= htmlspecialchars($notificacao['source'] ?? 'notification', ENT_QUOTES, 'UTF-8'); ?>"
                                    >
                                        <td>
                                            <span class="<?= badgeTipo($notificacao['tipo']); ?>">
                                                <?= htmlspecialchars($notificacao['tipo'], ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </td>

                                        <td class="td-title">
                                            <?= htmlspecialchars($notificacao['titulo'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>

                                        <td class="td-message">
                                            <?= htmlspecialchars($notificacao['mensagem'], ENT_QUOTES, 'UTF-8'); ?>
                                            <?php if (!empty($notificacao['imagem'])): ?>
                                                <div style="margin-top:6px;">
                                                    <small style="color:#198754;font-weight:600;">Contém imagem</small>
                                                </div>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars($notificacao['data'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>

                                        <td>
                                            <span class="<?= badgeStatus($notificacao['status']); ?>">
                                                <?= $notificacao['status'] === 'nao_lida' ? 'Não lida' : 'Lida'; ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="<?= badgePrioridade($notificacao['prioridade']); ?>">
                                                <?= ucfirst($notificacao['prioridade']); ?>
                                            </span>
                                        </td>

                                        <td>
                                            <div class="table-actions">
                                                <a href="#"
                                                   class="action-btn view btn-open-notify"
                                                   title="Visualizar"
                                                   data-id="<?= (int)$notificacao['id']; ?>"
                                                   data-source="<?= htmlspecialchars($notificacao['source'] ?? 'notification', ENT_QUOTES, 'UTF-8'); ?>"
                                                   data-tipo="<?= htmlspecialchars($notificacao['tipo'], ENT_QUOTES, 'UTF-8'); ?>"
                                                   data-titulo="<?= htmlspecialchars($notificacao['titulo'], ENT_QUOTES, 'UTF-8'); ?>"
                                                   data-mensagem="<?= htmlspecialchars($notificacao['mensagem'], ENT_QUOTES, 'UTF-8'); ?>"
                                                   data-data="<?= htmlspecialchars($notificacao['data'], ENT_QUOTES, 'UTF-8'); ?>"
                                                   data-status="<?= htmlspecialchars($notificacao['status'], ENT_QUOTES, 'UTF-8'); ?>"
                                                   data-prioridade="<?= htmlspecialchars($notificacao['prioridade'], ENT_QUOTES, 'UTF-8'); ?>"
                                                   data-ticket-id="<?= htmlspecialchars((string)($notificacao['ticket_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                   data-image="<?= htmlspecialchars($notificacao['imagem'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                                    <span class="material-icons">visibility</span>
                                                </a>

                                                <?php if (($notificacao['source'] ?? 'notification') === 'notification'): ?>
                                                    <a href="#" class="action-btn read" title="Marcar como lida">
                                                        <span class="material-icons">drafts</span>
                                                    </a>

                                                    <a href="#"
                                                       class="action-btn delete btn-delete-notify"
                                                       title="Excluir"
                                                       data-id="<?= (int)$notificacao['id']; ?>">
                                                        <span class="material-icons">delete</span>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="action-btn read" title="Aviso do administrador" style="opacity:.45; cursor:default;">
                                                        <span class="material-icons">campaign</span>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7">
                                        <div class="empty-state">
                                            <span class="material-icons">notifications_off</span>
                                            <p>Nenhuma notificação encontrada.</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <div class="notify-modal-backdrop" id="notifyModalBackdrop"></div>

    <div class="notify-modal" id="notifyModal" aria-hidden="true">
        <div class="notify-modal-header">
            <div>
                <h2 id="notifyModalTitle">Detalhes da notificação</h2>
                <p id="notifyModalMeta" class="notify-modal-meta">-</p>
            </div>

            <button type="button" class="notify-modal-close" id="notifyModalClose" title="Fechar">
                <span class="material-icons">close</span>
            </button>
        </div>

        <div class="notify-modal-body">
            <div class="notify-modal-badges">
                <span class="badge-tipo sistema" id="notifyModalTipo">Sistema</span>
                <span class="badge-status lida" id="notifyModalStatus">Lida</span>
                <span class="badge-prioridade media" id="notifyModalPrioridade">Média</span>
            </div>

            <div class="notify-modal-message">
                <p id="notifyModalMessage">-</p>
            </div>

            <div class="notify-modal-image-wrap" id="notifyModalImageWrap" style="display:none;">
                <img id="notifyModalImage" src="" alt="Imagem da notificação">
            </div>
        </div>

        <div class="notify-modal-footer">
            <div class="notify-modal-left-actions">
                <button type="button" class="btn btn-secondary" id="notifyModalMarkRead">
                    <span class="material-icons">drafts</span>
                    Marcar como lida
                </button>
            </div>

            <div class="notify-modal-right-actions">
                <button type="button" class="btn btn-primary" id="notifyModalGoTicket" style="display:none;">
                    <span class="material-icons">open_in_new</span>
                    Ir para chamado
                </button>

                <button type="button" class="btn btn-success" id="notifyModalConfirm" style="display:none;">
                    <span class="material-icons">check_circle</span>
                    Confirmar resolução
                </button>
            </div>
        </div>
    </div>

    <script>
    window.CSRF_TOKEN = <?= json_encode($csrfToken ?? ($_SESSION['csrf_token'] ?? ''), JSON_UNESCAPED_UNICODE) ?>;
    </script>
    <script src="includes/js/confirm-dialog.js?v=<?= ver('includes/js/confirm-dialog.js') ?>"></script>
    <script src="includes/js/notify.js?v=<?= ver('includes/js/notify.js') ?>"></script>
    <script>
    document.addEventListener("DOMContentLoaded", async () => {
        try {
            await fetch("includes/api/notificacoes/notifications_mark_all_read.php", {
                method: "POST",
                headers: {
                    "X-CSRF-TOKEN": <?= json_encode($csrfToken ?? ($_SESSION['csrf_token'] ?? ''), JSON_UNESCAPED_UNICODE) ?>
                },
                credentials: "same-origin"
            });

            await fetch("includes/api/notificacoes/admin_announcements_mark_all_read.php", {
                method: "POST",
                headers: {
                    "X-CSRF-TOKEN": <?= json_encode($csrfToken ?? ($_SESSION['csrf_token'] ?? ''), JSON_UNESCAPED_UNICODE) ?>
                },
                credentials: "same-origin"
            });

            const badge = document.getElementById("navNotifyBadge");
            if (badge) {
                badge.style.display = "none";
            }
        } catch (err) {
            console.error("Erro ao marcar notificações como lidas:", err);
        }
    });
    </script>
    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>

</body>
</html>
















