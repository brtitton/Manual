<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/environment.php';
require_once __DIR__ . '/includes/scheduled_tickets.php';
require_once __DIR__ . '/includes/config/chamados_v2_config.php';

$db = new Database();
$conn = $db->getConnection();
require_once __DIR__ . '/includes/components/perf_poll_inject.php';

if ($conn) {
    try {
        scheduled_tickets_reopen_due($conn);
    } catch (Throwable $e) {
        error_log('[AUTO-ABERTURA][ERRO] ' . $e->getMessage());
    }
}

$userId = (int)($_SESSION['user_id'] ?? 0);

$userNome  = 'Usuário';
$userCargo = 'Cargo';
$userFoto  = 'includes/logos/profile-img.png';
$userNivel = 'usuario';
$userGrupo = '0';
$userEmail = 'Sem email';
$userEmail_particular = 'Seu email';
$userLogin = '-';

if ($conn && $userId > 0) {
    try {
        $stmt = $conn->prepare("
            SELECT nome, email, email_particular, usuario, nivel, grupo, cargo, foto
            FROM usuarios
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmt->execute();

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result) {
            $userNome  = $result['nome'] ?? $userNome;
            $userEmail = $result['email'] ?? $userEmail;
			$userEmail_particular = $result['email_particular'] ?? $userEmail_particular;
            $userCargo = $result['cargo'] ?? $userCargo;
            $userNivel = $result['nivel'] ?? $userNivel;
			$userGrupo = $result['grupo'] ?? $userGrupo;
            $userFoto  = !empty($result['foto']) ? $result['foto'] : $userFoto;
            $userLogin = $result['usuario'] ?? $userLogin;
        }
    } catch (Exception $e) {
        // mantém padrão
    }
}

$linkChamados     = chamados_v2_ativo($userNivel) ? 'chamados_v2/index.php'     : 'chamados.php';
$linkAbrirChamado = 'openticket.php';
$linkDashboard    = chamados_v2_ativo($userNivel) ? 'chamados_v2/dashboard.php' : 'analytic.php';

if (
    empty($userFoto) ||
    !is_string($userFoto) ||
    (!filter_var($userFoto, FILTER_VALIDATE_URL) && !file_exists(__DIR__ . '/' . ltrim($userFoto, '/')))
) {
    $userFoto = 'includes/logos/profile-img.png';
}

date_default_timezone_set('America/Sao_Paulo');

$horaAtual = (int)date('H');
$saudacao = 'Bem-vindo';

if ($horaAtual >= 5 && $horaAtual < 12) {
    $saudacao = 'Bom dia';
} elseif ($horaAtual >= 12 && $horaAtual < 18) {
    $saudacao = 'Boa tarde';
} else {
    $saudacao = 'Boa noite';
}

$primeiroNome = trim(explode(' ', $userNome)[0] ?? $userNome);

$dias = [
    'Sunday' => 'Domingo',
    'Monday' => 'Segunda-feira',
    'Tuesday' => 'Terça-feira',
    'Wednesday' => 'Quarta-feira',
    'Thursday' => 'Quinta-feira',
    'Friday' => 'Sexta-feira',
    'Saturday' => 'Sábado'
];

$meses = [
    'January' => 'Janeiro',
    'February' => 'Fevereiro',
    'March' => 'Março',
    'April' => 'Abril',
    'May' => 'Maio',
    'June' => 'Junho',
    'July' => 'Julho',
    'August' => 'Agosto',
    'September' => 'Setembro',
    'October' => 'Outubro',
    'November' => 'Novembro',
    'December' => 'Dezembro'
];

$diaSemana = $dias[date('l')] ?? date('l');
$mesAtual  = $meses[date('F')] ?? date('F');
$dataFormatada = $diaSemana . ', ' . date('d') . ' de ' . $mesAtual . ' de ' . date('Y');

$resumoAbertos = '--';
$resumoAndamento = '--';
$resumoConcluidos = '--';
$qrChamadoPath = 'includes/logos/qr-chamado.jpeg';
$qrChamadoExiste = file_exists(__DIR__ . '/' . $qrChamadoPath);

try {
    if ($conn) {
        $stmtAbertos = $conn->prepare("SELECT COUNT(*) FROM chamados WHERE UPPER(status) = 'ABERTO'");
        $stmtAbertos->execute();
        $resumoAbertos = (string)$stmtAbertos->fetchColumn();

        $stmtAndamento = $conn->prepare("SELECT COUNT(*) FROM chamados WHERE UPPER(status) IN ('EM ANDAMENTO', 'ANDAMENTO', 'PENDENTE')");
        $stmtAndamento->execute();
        $resumoAndamento = (string)$stmtAndamento->fetchColumn();

        $stmtConcluidos = $conn->prepare("SELECT COUNT(*) FROM chamados WHERE UPPER(status) IN ('CONCLUIDO', 'CONCLUÍDO', 'FECHADO', 'FINALIZADO')");
        $stmtConcluidos->execute();
        $resumoConcluidos = (string)$stmtConcluidos->fetchColumn();
    }
} catch (Exception $e) {
    // mantém --
}
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Sistema de Chamados - Home</title>

    <script>
        (function() {
            var serverV = '<?= defined('CACHE_V') ? CACHE_V : '0' ?>';
            var storedV = '';
            try { storedV = localStorage.getItem('glpi_cache_v') || ''; } catch(e) {}
            if (serverV !== '0' && storedV !== serverV) {
                try { localStorage.setItem('glpi_cache_v', serverV); } catch(e) {}
                window.location.reload(true);
            }
        })();
    </script>
    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-icons-local.css">
    <link rel="stylesheet" href="<?= css_min('includes/css/app-home.css') ?>" />
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <script>
        (function() {
            if (document.documentElement.hasAttribute('data-theme')) return;
            var temaSalvo = 'light';
            var acessibilidadeSalva = '';
            try { temaSalvo = localStorage.getItem('glpi-theme') || 'light'; } catch (e) {}
            try { acessibilidadeSalva = localStorage.getItem('glpi-a11y-mode') || ''; } catch (e) {}
            document.documentElement.setAttribute('data-theme', temaSalvo);
            document.documentElement.setAttribute('data-a11y', acessibilidadeSalva);
        })();
    </script>
    <script src="includes/debug_console.php?page=home.php&v=20260509_debug"></script>
<script src="includes/js/toast.js" defer></script>
<script src="includes/js/sidebar.js" defer></script>
<script src="includes/js/performance-beacon.js" defer></script>
</head>
<body class="<?= htmlspecialchars(function_exists('app_environment_body_class') ? app_environment_body_class() : '', ENT_QUOTES, 'UTF-8') ?>">
    <?php if (isset($_SESSION['flash_message'])):
        $flashMessage = $_SESSION['flash_message'];
        $flashType    = $_SESSION['flash_type'] ?? 'success';
        $flashLink    = !empty($_SESSION['password_reset_link']) ? $_SESSION['password_reset_link'] : null;
        $hasPasswordResetLink = $flashLink !== null;
        unset($_SESSION['flash_message'], $_SESSION['flash_type'], $_SESSION['password_reset_link']);
    ?>
        <?php if ($hasPasswordResetLink): ?>
        <!-- Flash com link: mantém visível porque usuário precisa clicar -->
        <div class="home-flash home-flash-<?= htmlspecialchars($flashType, ENT_QUOTES, 'UTF-8') ?>" id="homeFlashMessage">
            <span class="material-icons">
                <?= $flashType === 'warning' ? 'warning' : ($flashType === 'error' ? 'error' : 'check_circle') ?>
            </span>
            <span><?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?></span>
            <a class="password-reset-flash-link" href="<?= htmlspecialchars($flashLink, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">
                Abrir alteração de senha
            </a>
        </div>
        <?php else: ?>
        <!-- Toast centralizado padrão (cor do tema do usuário) -->
        <script>
            (function () {
                var msg  = <?= json_encode($flashMessage, JSON_UNESCAPED_UNICODE) ?>;
                var type = <?= json_encode($flashType,    JSON_UNESCAPED_UNICODE) ?>;
                function fire() {
                    if (typeof window.showToast === 'function') window.showToast(msg, type);
                    else setTimeout(fire, 50);
                }
                if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fire);
                else fire();
            })();
        </script>
        <?php endif; ?>
    <?php endif; ?>

    <?php require_once 'includes/components/sidebar.php'; ?>

    <button type="button" class="theme-toggle theme-toggle-home" data-theme-toggle aria-label="Alternar tema">
        <span class="material-icons" data-theme-icon>dark_mode</span>
        <span data-theme-label>Escuro</span>
    </button>

    <main>
        <section class="hero-card">
            <div class="hero-content">
                <div class="hero-badge">
                    <span class="material-icons">bolt</span>
                    Central de atendimento
                </div>

                <p class="hero-kicker"><?= htmlspecialchars($saudacao) ?>, <?= htmlspecialchars($primeiroNome) ?> 👋</p> 
<!--                <p class="hero-kicker"><?= htmlspecialchars($saudacao) ?>, <?= htmlspecialchars($userEmail) ?> 👋</p>  -->
                <h1>Precisou? a <span class="nome-destaque">T.I</span> resolve</h1>

                <p class="descricao">
                    Gerencie seus chamados, acompanhe notificações e acesse rapidamente as funções principais do sistema em um só lugar.
                </p>

                <div class="hero-actions">
                    <a href="<?= $linkAbrirChamado ?>" class="btn btn-primary">
                        <span class="material-icons">add_circle</span>
                        Abrir chamado
                    </a>

                    <a href="<?= $linkChamados ?>" class="btn btn-secondary">
                        <span class="material-icons">list_alt</span>
                        Ver chamados
                    </a>

                    <button type="button" class="btn btn-qr" id="abrirQrChamado">
                        <span class="material-icons">qr_code_2</span>
                        QR Code
                    </button>
                </div>

                <div class="hero-meta">
                    <div class="hero-meta-item">
                        <span class="material-icons">calendar_month</span>
                        <span><?= htmlspecialchars($dataFormatada) ?></span>
                    </div>

                    <div class="hero-meta-item">
                        <span class="material-icons">badge</span>
                        <span><?= htmlspecialchars($userCargo) ?></span>
                    </div>

                    <div class="hero-meta-item">
                        <span class="material-icons">alternate_email</span>
                        <span><?= htmlspecialchars($userLogin) ?></span>
                    </div>
                </div>
            </div>

            <div class="hero-visual">
                <div class="visual-card">
                    <div class="visual-card-top">
                        <span class="material-icons">support_agent</span>
                        <strong>Painel T.I</strong>
                    </div>

                    <img class="hero-logo" src="includes/logos/HD.png" alt="Logo do sistema" />

                    <div class="visual-mini-grid">
                        <div class="mini-chip">
                            <span class="material-icons">flash_on</span>
                            Atendimento rápido
                        </div>

                        <div class="mini-chip">
                            <span class="material-icons">notifications</span>
                            Alertas em tempo real
                        </div>

                        <div class="mini-chip">
                            <span class="material-icons">shield</span>
                            Gestão segura
                        </div>
                    </div>
                </div>

                <div class="deco deco-azul"></div>
                <div class="deco deco-verde"></div>
                <div class="deco deco-amarelo"></div>
                <div class="deco deco-rosa"></div>
                <div class="deco deco-x"><span>X</span></div>
            </div>
        </section>

        <section class="stats-grid">
            <article class="stat-card">
                <div class="stat-icon">
                    <span class="material-icons">mark_email_unread</span>
                </div>
                <div class="stat-info">
                    <small>Chamados abertos</small>
                    <strong><?= htmlspecialchars($resumoAbertos) ?></strong>
                </div>
            </article>

            <article class="stat-card">
                <div class="stat-icon">
                    <span class="material-icons">pending_actions</span>
                </div>
                <div class="stat-info">
                    <small>Em andamento</small>
                    <strong><?= htmlspecialchars($resumoAndamento) ?></strong>
                </div>
            </article>

            <article class="stat-card">
                <div class="stat-icon">
                    <span class="material-icons">task_alt</span>
                </div>
                <div class="stat-info">
                    <small>Concluídos</small>
                    <strong><?= htmlspecialchars($resumoConcluidos) ?></strong>
                </div>
            </article>
        </section>

        <section class="content-grid content-grid-single">
            <div class="right-column full-width-grid">
                <div class="panel">
                    <div class="panel-header">
                        <div>
                            <h2>Resumo da conta</h2>
                            <p>Informações rápidas do usuário logado.</p>
                        </div>
                    </div>

                    <div class="account-box">
                        <div class="account-top">
                            <img src="<?= htmlspecialchars($userFoto) ?>" alt="Foto do usuário">
                            <div>
                                <strong><?= htmlspecialchars($userNome) ?></strong>
                                <span><?= htmlspecialchars($userCargo) ?></span>
                            </div>
                        </div>

                        <div class="account-list">
                            <div class="account-item">
                                <span class="material-icons">mail</span>
                                <div>
                                    <label>E-mail</label>
                                    <p><?= htmlspecialchars($userEmail) ?></p>
                                </div>
                            </div>

                            <div class="account-item">
                                <span class="material-icons">person</span>
                                <div>
                                    <label>Login</label>
                                    <p><?= htmlspecialchars($userLogin) ?></p>
                                </div>
                            </div>

                            <div class="account-item">
                                <span class="material-icons">verified_user</span>
                                <div>
                                    <label>Nível</label>
                                    <p><?= htmlspecialchars($userNivel) ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-header">
                        <div>
                            <h2>Atalhos úteis</h2>
                            <p>Acessos rápidos do sistema.</p>
                        </div>
                    </div>

                    <div class="tips-list">
                        <a href="<?= $linkAbrirChamado ?>" class="tip-card">
                            <span class="material-icons">build</span>
                            <div>
                                <strong>Novo atendimento</strong>
                                <p>Abra uma solicitação para suporte, e-mail, usuário ou serviço.</p>
                            </div>
                        </a>

                        <a href="notify.php" class="tip-card">
                            <span class="material-icons">notifications</span>
                            <div>
                                <strong>Central de avisos</strong>
                                <p>Acompanhe respostas, mudanças de status e recados do sistema.</p>
                            </div>
                        </a>

                        <a href="profile.php" class="tip-card">
                            <span class="material-icons">manage_accounts</span>
                            <div>
                                <strong>Atualizar perfil</strong>
                                <p>Confira seus dados cadastrais e imagem de perfil.</p>
                            </div>
                        </a>

                        <button type="button" class="tip-card tip-card-button" id="atalhoQrChamado">
                            <span class="material-icons">qr_code_2</span>
                            <div>
                                <strong>QR Code para celular</strong>
                                <p>Mostre o QR Code para abrir chamado pelo navegador do celular.</p>
                            </div>
                        </button>

                        <?php if (Permissions::isAdminLevel($userNivel)): ?>
                            <a href="admin.php" class="tip-card">
                                <span class="material-icons">admin_panel_settings</span>
                                <div>
                                    <strong>Painel administrativo</strong>
                                    <p>Gerencie usuários, tipos de chamados e configurações gerais.</p>
                                </div>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <div class="qr-modal" id="qrChamadoModal" aria-hidden="true">
        <div class="qr-modal-backdrop" data-qr-fechar></div>

        <section class="qr-modal-card" role="dialog" aria-modal="true" aria-labelledby="qrChamadoTitulo">
            <button type="button" class="qr-modal-close" data-qr-fechar aria-label="Fechar QR Code">
                <span class="material-icons">close</span>
            </button>

            <div class="qr-modal-heading">
                <span class="material-icons">qr_code_2</span>
                <div>
                    <h2 id="qrChamadoTitulo">Abrir chamado pelo celular</h2>
                    <p>Escaneie o QR Code para acessar o sistema pelo navegador do celular.</p>
                </div>
            </div>

            <div class="qr-image-wrap">
                <?php if ($qrChamadoExiste): ?>
                    <img src="<?= htmlspecialchars($qrChamadoPath) ?>?v=20260509" alt="QR Code para abrir chamado pelo celular">
                <?php else: ?>
                    <div class="qr-placeholder">
                        <span class="material-icons">image</span>
                        <strong>QR Code ainda não encontrado</strong>
                        <small>Salve a imagem em includes/logos/qr-chamado.jpeg para ela aparecer aqui.</small>
                    </div>
                <?php endif; ?>
            </div>

            <a href="<?= $linkAbrirChamado ?>" class="qr-open-link">
                <span class="material-icons">open_in_new</span>
                Abrir chamado nesta tela
            </a>
        </section>
    </div>

    <?php perf_inject_poll_js($conn, 'home'); ?>
    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>
    <script src="includes/js/theme-widget.js?v=<?= ver('includes/js/theme-widget.js') ?>"></script>
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        document.querySelectorAll('.submenu-toggle').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                let item = btn.parentElement;
                item.classList.toggle('open');
            });
        });

        const btn = document.getElementById('sidebar-toggle');
        const icon = document.getElementById('sidebar-toggle-icon');
        const sidebar = document.querySelector('.sidebar');

        function updateBtnPosition() {
            if (sidebar.classList.contains('fixa') || sidebar.matches(':hover')) {
                btn.classList.add('expanded');
            } else {
                btn.classList.remove('expanded');
            }
        }

        if (btn && sidebar && icon) {
            btn.addEventListener('click', function() {
                sidebar.classList.toggle('fixa');
                icon.textContent = sidebar.classList.contains('fixa') ? "close" : "chevron_right";
                updateBtnPosition();
            });

            sidebar.addEventListener('mouseenter', updateBtnPosition);
            sidebar.addEventListener('mouseleave', updateBtnPosition);
        }

        const qrModal = document.getElementById('qrChamadoModal');
        const qrOpenButtons = [
            document.getElementById('abrirQrChamado'),
            document.getElementById('atalhoQrChamado')
        ].filter(Boolean);

        function abrirQrModal() {
            if (!qrModal) return;
            qrModal.classList.add('is-open');
            qrModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('qr-modal-open');
        }

        function fecharQrModal() {
            if (!qrModal) return;
            qrModal.classList.remove('is-open');
            qrModal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('qr-modal-open');
        }

        qrOpenButtons.forEach(function(button) {
            button.addEventListener('click', abrirQrModal);
        });

        document.querySelectorAll('[data-qr-fechar]').forEach(function(button) {
            button.addEventListener('click', fecharQrModal);
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                fecharQrModal();
            }
        });
    });
    </script>

</body>
</html>















