<?php
require_once __DIR__ . '/includes/security.php';
security_require_admin_or_developer_redirect('home.php');
header('Content-Type: text/html; charset=UTF-8');

$userLevel = Permissions::currentLevel();
$isAdmin = security_is_admin();
$isDeveloper = security_is_developer();

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/classes/EnvComparator.php';
require_once __DIR__ . '/includes/classes/ModuleRegistryAuditor.php';
require_once __DIR__ . '/includes/classes/AppSettings.php';
require_once __DIR__ . '/includes/components/perf_poll_inject.php';
$_perfDb   = new Database();
$_perfConn = $_perfDb->getConnection();
$vis       = AppSettings::getGroup($_perfConn, 'admin_visibility');

if (!function_exists('vis_is_on')) {
    function vis_is_on(array $vis, string $key): bool
    {
        return ($vis[$key] ?? '1') === '1';
    }
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Admin - AUTO</title>

    <!-- CSRF disponível cedo (partials de Configurações do Sistema usam no parse) -->
    <script>window.CSRF_TOKEN = <?= json_encode($_SESSION['csrf_token']) ?>;</script>

    <!-- FONTES LOCAIS -->
    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-icons-local.css">

    <!-- CSS PRINCIPAL -->
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>" />
    <link rel="stylesheet" href="includes/css/components/perf-toggle.css?v=<?= ver('includes/css/components/perf-toggle.css') ?>" />
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <script src="includes/debug_console.php?page=admin.php&v=20260509_debug"></script>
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
        <div class="admin-page">
            <div class="page-header">
                <div class="page-header-content">
                    <h1>Painel de Administração</h1>
                    <p>Gerencie configurações e recursos do sistema</p>
                </div>
                <div class="page-header-actions">
                    <a href="home.php" class="btn-back">
                        <span class="material-icons">arrow_back</span>
                        Voltar
                    </a>
                </div>
            </div>

            <div class="admin-grid">
                <?php if ($isAdmin): ?>
                <?php if (vis_is_on($vis, 'admin_vis_card_chamados')): ?>
                <div class="card" data-target="chamados"><span class="material-symbols-outlined">confirmation_number</span><strong>Chamados</strong></div>
                <?php endif; ?>
                <?php if (vis_is_on($vis, 'admin_vis_card_avisos')): ?>
                <div class="card" data-target="avisos"><span class="material-symbols-outlined">campaign</span><strong>Avisos</strong></div>
                <?php endif; ?>
                <?php if (vis_is_on($vis, 'admin_vis_card_tarefas')): ?>
                <div class="card" data-target="tarefas"><span class="material-symbols-outlined">event_repeat</span><strong>Agendamento de Tarefas</strong></div>
                <?php endif; ?>
                <?php if (vis_is_on($vis, 'admin_vis_card_auditoria')): ?>
                <div class="card" data-target="auditoria"><span class="material-symbols-outlined">manage_search</span><strong>Auditoria</strong></div>
                <?php endif; ?>
                <?php if (vis_is_on($vis, 'admin_vis_card_gestao_conhecimento')): ?>
                <div class="card" onclick="window.location.href='kb_v2.php'"><span class="material-symbols-outlined">school</span><strong>Gestão do Conhecimento</strong></div>
                <?php endif; ?>
                <?php endif; ?>
                <?php if ($isDeveloper): ?>
                <?php if (vis_is_on($vis, 'admin_vis_card_check_servidor')): ?>
                <div class="card" data-target="checkServidor"><span class="material-symbols-outlined">health_and_safety</span><strong>Check servidor</strong></div>
                <?php endif; ?>
                <?php endif; ?>
                <?php if ($isAdmin || $isDeveloper): ?>
                <?php if (vis_is_on($vis, 'admin_vis_card_automacao')): ?>
                <div class="card" data-target="automacao"><span class="material-symbols-outlined">settings_ethernet</span><strong>Automação</strong></div>
                <?php endif; ?>
                <?php if (vis_is_on($vis, 'admin_vis_card_automacao_studio')): ?>
                <div class="card" onclick="window.location.href='automationstudio.php'"><span class="material-symbols-outlined">account_tree</span><strong>Automação Studio</strong></div>
                <?php endif; ?>
                <div class="card" data-target="configuracoesSistema"><span class="material-symbols-outlined">tune</span><strong>Configurações do Sistema</strong></div>
                <?php endif; ?>
                <?php if ($isDeveloper): ?>
                <?php if (vis_is_on($vis, 'admin_vis_card_formularios')): ?>
                <div class="card" data-target="formulariosDinamicos"><span class="material-symbols-outlined">dynamic_form</span><strong>Formulários Dinâmicos</strong></div>
                <?php endif; ?>
                <?php endif; ?>
                <?php if ($isAdmin): ?>
                <?php if (vis_is_on($vis, 'admin_vis_card_usuarios')): ?>
                <div class="card" data-target="usuarios"><span class="material-symbols-outlined">groups</span><strong>Usuários</strong></div>
                <?php endif; ?>
                <?php if (vis_is_on($vis, 'admin_vis_card_informacoes')): ?>
                <div class="card" data-target="informacoes"><span class="material-symbols-outlined">info</span><strong>Informações</strong></div>
                <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="admin-content">

                <!-- ABA CHAMADOS -->
                <div id="chamados" class="content-section">
                    <div class="chamados-subnav">
                        <?php if (vis_is_on($vis, 'admin_vis_cham_tipos')): ?>
                        <button class="chamados-subtab" type="button" data-subtab="tiposChamado">
                            <span class="material-symbols-outlined">category</span>
                            Tipos de chamados
                        </button>
                        <?php endif; ?>

                        <?php if (vis_is_on($vis, 'admin_vis_cham_atribuir')): ?>
                        <button class="chamados-subtab" type="button" data-subtab="atribuirChamado">
                            <span class="material-symbols-outlined">assignment_ind</span>
                            Atribuir chamado
                        </button>
                        <?php endif; ?>

                        <?php if (vis_is_on($vis, 'admin_vis_cham_sla')): ?>
                        <button class="chamados-subtab" type="button" data-subtab="slaChamado">
                            <span class="material-symbols-outlined">timer</span>
                            SLA
                        </button>
                        <?php endif; ?>

                        <?php if (vis_is_on($vis, 'admin_vis_cham_usuario_novo')): ?>
                        <button class="chamados-subtab" type="button" data-subtab="usuarioNovoAcessos">
                            <span class="material-symbols-outlined">person_add</span>
                            Usuário Novo
                        </button>
                        <?php endif; ?>

                        <?php if (vis_is_on($vis, 'admin_vis_cham_templates')): ?>
                        <button class="chamados-subtab" type="button" data-subtab="templatesChamado">
                            <span class="material-symbols-outlined">quickreply</span>
                            Respostas Rápidas
                        </button>
                        <?php endif; ?>

                        <?php if (vis_is_on($vis, 'admin_vis_cham_workflow')): ?>
                        <button class="chamados-subtab" type="button" data-subtab="workflowChamado">
                            <span class="material-icons">swap_horiz</span>
                            Workflow
                        </button>
                        <?php endif; ?>
                    </div>

                    <!-- SUBABA: TIPOS -->
                    <?php if (vis_is_on($vis, 'admin_vis_cham_tipos')): ?>
                    <div id="tiposChamado" class="chamados-subcontent">
                        <div class="ticket-types-header">
                            <h2>Tipos de Chamado</h2>
                            <button class="btn-add-type" id="btnAddTipo" type="button">
                                <span class="material-symbols-outlined">add</span>
                                Novo tipo
                            </button>
                        </div>

                        <div class="produtos-grid admin-mode" id="tiposGrid">
                            <div class="loading-types">Carregando tipos...</div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- SUBABA: ATRIBUIR -->
                    <?php if (vis_is_on($vis, 'admin_vis_cham_atribuir')): ?>
                    <div id="atribuirChamado" class="chamados-subcontent">
                        <div class="assign-section">

                            <div class="assign-header">
                                <div class="assign-header-left">
                                    <h2>Atribuir chamado</h2>
                                    <p>
                                        Abra e atribua chamados manualmente para agilizar o atendimento da equipe de T.I.
                                    </p>
                                </div>

                                <div class="assign-header-right">
                                    <button class="btn-add-type" id="btnNovoChamadoTI" type="button">
                                        <span class="material-symbols-outlined">add_task</span>
                                        Novo chamado pela T.I
                                    </button>
                                </div>
                            </div>

                            <div class="assign-stats">
                                <div class="assign-stat-card">
                                    <div class="assign-stat-icon blue">
                                        <span class="material-symbols-outlined">assignment</span>
                                    </div>
                                    <div class="assign-stat-content">
                                        <span>Total</span>
                                        <strong id="assignTotal">0</strong>
                                    </div>
                                </div>

                                <div class="assign-stat-card">
                                    <div class="assign-stat-icon orange">
                                        <span class="material-symbols-outlined">schedule</span>
                                    </div>
                                    <div class="assign-stat-content">
                                        <span>Pendentes</span>
                                        <strong id="assignPendentes">0</strong>
                                    </div>
                                </div>

                                <div class="assign-stat-card">
                                    <div class="assign-stat-icon green">
                                        <span class="material-symbols-outlined">task_alt</span>
                                    </div>
                                    <div class="assign-stat-content">
                                        <span>Concluídos</span>
                                        <strong id="assignConcluidos">0</strong>
                                    </div>
                                </div>

                                <div class="assign-stat-card">
                                    <div class="assign-stat-icon purple">
                                        <span class="material-symbols-outlined">person</span>
                                    </div>
                                    <div class="assign-stat-content">
                                        <span>Técnicos</span>
                                        <strong id="assignTecnicos">0</strong>
                                    </div>
                                </div>
                            </div>

                            <div class="assign-table-card">
                                <div class="assign-table-topbar">
                                    <div class="assign-table-title">
                                        <h3>Chamados atribuídos</h3>
                                        <span id="assignTableCount">0 registros</span>
                                    </div>

                                    <div class="assign-table-actions">
                                        <input type="text" id="assignSearch" placeholder="Buscar chamado..." />
                                        <select id="assignStatusFilter">
                                            <option value="">Todos status</option>
                                            <option value="pendente">Pendente</option>
                                            <option value="em_andamento">Em andamento</option>
                                            <option value="concluido">Concluído</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="table-responsive">
                                    <table class="notifications-table assign-table" id="atribuirChamadoTable">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Solicitante</th>
                                                <th>Tipo</th>
                                                <th>Título</th>
                                                <th>Técnico</th>
                                                <th>Status</th>
                                                <th>Data</th>
                                                <th>Ações</th>
                                            </tr>
                                        </thead>
                                        <tbody id="atribuirChamadoTableBody">
                                            <tr>
                                                <td colspan="8">
                                                    <div class="assign-empty-state">
                                                        <span class="material-symbols-outlined">assignment_late</span>
                                                        <h4>Nenhum chamado atribuído ainda</h4>
                                                        <p>
                                                            Quando a equipe de T.I criar chamados manualmente, eles aparecerão aqui.
                                                        </p>
                                                        <button class="btn-add-type" id="btnNovoChamadoTIEmpty" type="button">
                                                            <span class="material-symbols-outlined">add_task</span>
                                                            Criar primeiro chamado
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- SUBABA: SLA -->
                    <?php if (vis_is_on($vis, 'admin_vis_cham_sla')): ?>
                    <div id="slaChamado" class="chamados-subcontent">
                        <?php require __DIR__ . '/includes/partials/admin_sla_panel.php'; ?>
                    </div>
                    <?php endif; ?>

                    <!-- SUBABA: TEMPLATES DE RESPOSTA -->
                    <?php if (vis_is_on($vis, 'admin_vis_cham_templates')): ?>
                    <div id="templatesChamado" class="chamados-subcontent">
                        <?php require __DIR__ . '/includes/partials/admin_templates_panel.php'; ?>
                    </div>
                    <?php endif; ?>

                    <!-- SUBABA: WORKFLOW -->
                    <?php if (vis_is_on($vis, 'admin_vis_cham_workflow')): ?>
                    <div id="workflowChamado" class="chamados-subcontent">
                        <?php require __DIR__ . '/includes/partials/admin_workflow_panel.php'; ?>
                    </div>
                    <?php endif; ?>

                    <!-- SUBABA: USUÁRIO NOVO - ACESSOS -->
                    <?php if (vis_is_on($vis, 'admin_vis_cham_usuario_novo')): ?>
                    <div id="usuarioNovoAcessos" class="chamados-subcontent">
                        <div class="ticket-types-header">
                            <h2>Acessos — Formulário Usuário Novo</h2>
                            <button class="btn-add-type" id="btnNovoAcesso" type="button">
                                <span class="material-symbols-outlined">add</span>
                                Novo acesso
                            </button>
                        </div>
                        <p style="color:#6b7280;font-size:13px;margin-bottom:16px;">
                            Configure os acessos que aparecerão no formulário de cadastro de novo usuário.
                            O campo "Perfil" aparece apenas quando marcado como obrigatório.
                        </p>
                        <div class="table-card">
                            <div class="table-responsive">
                                <table class="notifications-table" id="acessosNuTable">
                                    <thead>
                                        <tr>
                                            <th>Nome</th>
                                            <th>Exige perfil</th>
                                            <th>Ativo</th>
                                            <th>Ordem</th>
                                            <th>Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody id="acessosNuTableBody">
                                        <tr><td colspan="5" style="text-align:center;color:#9ca3af;padding:20px;">Carregando...</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <?php require __DIR__ . '/includes/partials/admin_notifications_panel.php'; ?>
                <?php require __DIR__ . '/includes/partials/admin_scheduled_tasks_panel.php'; ?>
                <?php if ($isDeveloper) require __DIR__ . '/includes/partials/admin_server_check_panel.php'; ?>
                <?php if ($isAdmin || $isDeveloper): ?>
                <!-- ABA CONFIGURAÇÕES DO SISTEMA -->
                <div id="configuracoesSistema" class="content-section">
                    <div class="system-settings-panel">
                        <div class="system-settings-header">
                            <span class="material-symbols-outlined server-check-icon">tune</span>
                            <div>
                                <h2>Configurações do Sistema</h2>
                                <p>Calendário operacional, ambiente, sessão e ajustes técnicos controlados conforme o perfil de acesso.</p>
                            </div>
                        </div>

                        <div class="server-accordion-list">
                            <?php if ($isDeveloper): ?>
                            <?php if (vis_is_on($vis, 'admin_vis_conf_sessao')): ?>
                            <details class="server-accordion">
                                <summary>
                                    <span class="material-symbols-outlined">timer</span>
                                    <div>
                                        <strong>Sessão, ambiente e diagnóstico</strong>
                                        <small>Controle tempo de inatividade, fuso horário, ambiente e debug no console/F12.</small>
                                    </div>
                                </summary>
                                <div class="server-accordion-body">
                                    <form class="system-settings-form" id="systemSettingsForm">
                                        <label>
                                            Tempo de sessão sem movimentação
                                            <div class="system-settings-input-suffix">
                                                <input type="number" id="settingSessionTimeoutMinutes" min="5" max="240" step="1" required>
                                                <span>minutos</span>
                                            </div>
                                            <small>Após esse período sem mouse, teclado, toque, rolagem ou clique, o usuário será desconectado automaticamente.</small>
                                        </label>

                                        <label>
                                            Fuso horário da aplicação
                                            <select id="settingAppTimezone" required></select>
                                            <small>Afeta datas geradas pelo PHP, auditoria, relatórios e rotinas internas.</small>
                                        </label>

                                        <label>
                                            Ambiente atual
                                            <select id="settingAppEnvironment" required></select>
                                            <small>Use para diferenciar Local, Homologação e Produção nas rotinas técnicas.</small>
                                        </label>

                                        <label>
                                            Debug no console/F12
                                            <select id="settingDebugConsoleMode" required></select>
                                            <small>Modo Automático mantém debug em localhost e administradores. Ativado libera também para desenvolvedores.</small>
                                        </label>

                                        <div class="system-settings-status" id="systemSettingsStatus">
                                            <span class="material-symbols-outlined">info</span>
                                            <p>Clique em Carregar configurações para consultar os valores atuais.</p>
                                        </div>

                                        <div class="dynamic-form-actions system-settings-actions">
                                            <button type="button" class="btn-secondary" id="btnReloadSystemSettings">
                                                <span class="material-symbols-outlined">refresh</span>
                                                Carregar configurações
                                            </button>
                                            <button type="submit" class="btn-add-type">
                                                <span class="material-symbols-outlined">save</span>
                                                Salvar configurações
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </details>
                            <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($isDeveloper): ?>
                            <?php if (vis_is_on($vis, 'admin_vis_conf_smtp')): ?>
                            <!-- SMTP -->
                            <details class="server-accordion" id="accordionSmtp">
                                <summary>
                                    <span class="material-symbols-outlined">email</span>
                                    <div>
                                        <strong>E-mail (SMTP)</strong>
                                        <small>Servidor de envio de e-mails, remetente e autenticação.</small>
                                    </div>
                                </summary>
                                <div class="server-accordion-body">
                                    <form class="system-settings-form" id="smtpSettingsForm">
                                        <div class="cfg-field-row">
                                            <label style="flex:2">
                                                Servidor SMTP (Host)
                                                <input type="text" id="smtpHost" maxlength="120" placeholder="smtp.exemplo.com.br">
                                            </label>
                                            <label style="flex:0;min-width:90px">
                                                Porta
                                                <input type="number" id="smtpPort" min="1" max="65535" value="587">
                                            </label>
                                            <label style="flex:1">
                                                Segurança
                                                <select id="smtpSecure">
                                                    <option value="">Nenhuma</option>
                                                    <option value="tls">TLS</option>
                                                    <option value="ssl">SSL</option>
                                                </select>
                                            </label>
                                        </div>
                                        <div class="cfg-field-row">
                                            <label style="flex:1">
                                                Autenticação
                                                <select id="smtpAuth">
                                                    <option value="1">Sim</option>
                                                    <option value="0">Não</option>
                                                </select>
                                            </label>
                                            <label style="flex:2">
                                                Usuário SMTP
                                                <input type="text" id="smtpUser" maxlength="120" autocomplete="off">
                                            </label>
                                            <label style="flex:2">
                                                Senha SMTP
                                                <div style="position:relative">
                                                    <input type="password" id="smtpPass" maxlength="200" autocomplete="new-password" style="width:100%;box-sizing:border-box;padding-right:36px">
                                                    <button type="button" onclick="toggleAdminPassVis('smtpPass',this)" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-secondary,#94a3b8);padding:0;display:flex;align-items:center">
                                                        <span class="material-symbols-outlined" style="font-size:18px">visibility</span>
                                                    </button>
                                                </div>
                                                <small>Deixe em branco para manter a senha atual.</small>
                                            </label>
                                        </div>
                                        <div class="cfg-field-row">
                                            <label style="flex:2">
                                                E-mail remetente (From)
                                                <input type="email" id="smtpFromEmail" maxlength="120" placeholder="suporte@empresa.com.br">
                                            </label>
                                            <label style="flex:2">
                                                Nome remetente
                                                <input type="text" id="smtpFromName" maxlength="80" value="Sistema AUTO">
                                            </label>
                                        </div>
                                        <div class="cfg-field-row" style="align-items:flex-end">
                                            <label style="flex:2">
                                                Testar envio — e-mail de destino
                                                <input type="email" id="smtpTestTo" maxlength="120" placeholder="meu@email.com">
                                            </label>
                                            <button type="button" class="btn-secondary" id="btnTestSmtp" style="flex:0;white-space:nowrap">
                                                <span class="material-symbols-outlined">send</span>
                                                Enviar teste
                                            </button>
                                        </div>
                                        <div class="system-settings-status" id="smtpSettingsStatus">
                                            <span class="material-symbols-outlined">info</span>
                                            <p>Clique em Carregar para consultar os valores atuais.</p>
                                        </div>
                                        <div class="dynamic-form-actions system-settings-actions">
                                            <button type="button" class="btn-secondary" id="btnReloadSmtp">
                                                <span class="material-symbols-outlined">refresh</span>
                                                Carregar
                                            </button>
                                            <button type="submit" class="btn-add-type">
                                                <span class="material-symbols-outlined">save</span>
                                                Salvar SMTP
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </details>
                            <?php endif; ?>

                            <?php if (vis_is_on($vis, 'admin_vis_conf_seguranca')): ?>
                            <!-- Segurança -->
                            <details class="server-accordion" id="accordionSecurity">
                                <summary>
                                    <span class="material-symbols-outlined">security</span>
                                    <div>
                                        <strong>Segurança e política de senha</strong>
                                        <small>Bloqueio de login, timeout e requisitos de senha.</small>
                                    </div>
                                </summary>
                                <div class="server-accordion-body">
                                    <form class="system-settings-form" id="securitySettingsForm">
                                        <div class="cfg-field-row">
                                            <label style="flex:2">
                                                Máx. tentativas de login
                                                <input type="number" id="secLoginMaxAttempts" min="3" max="20" value="5">
                                                <small>Bloqueio após N falhas (3–20)</small>
                                            </label>
                                            <label style="flex:2">
                                                Bloqueio de login (minutos)
                                                <input type="number" id="secLoginLockoutMinutes" min="1" max="1440" value="15">
                                            </label>
                                        </div>
                                        <div class="cfg-field-row">
                                            <label style="flex:1">
                                                Comprimento mínimo de senha
                                                <input type="number" id="secPasswordMinLength" min="6" max="32" value="8">
                                            </label>
                                            <label style="flex:1">
                                                Exigir maiúscula
                                                <select id="secPasswordRequireUppercase">
                                                    <option value="0">Não</option>
                                                    <option value="1">Sim</option>
                                                </select>
                                            </label>
                                            <label style="flex:1">
                                                Exigir número
                                                <select id="secPasswordRequireNumber">
                                                    <option value="0">Não</option>
                                                    <option value="1">Sim</option>
                                                </select>
                                            </label>
                                            <label style="flex:1">
                                                Exigir símbolo
                                                <select id="secPasswordRequireSpecial">
                                                    <option value="0">Não</option>
                                                    <option value="1">Sim</option>
                                                </select>
                                            </label>
                                        </div>
                                        <div class="cfg-field-row">
                                            <label style="flex:1">
                                                Avisar o usuário por e-mail ao bloquear (máx. tentativas)
                                                <select id="secEmailUserOnLock">
                                                    <option value="1">Sim</option>
                                                    <option value="0">Não</option>
                                                </select>
                                                <small>Ao atingir o máximo de tentativas, envia e-mail ao usuário avisando do bloqueio.</small>
                                            </label>
                                        </div>
                                        <div class="cfg-field-row">
                                            <label style="flex:1">
                                                Tempo mínimo da página de senha (segundos)
                                                <input type="number" id="secPasswordLinkMinSeconds" min="10" max="3600" value="300">
                                                <small>Mínimo que a página de definição de senha ficará aberta.</small>
                                            </label>
                                            <label style="flex:1">
                                                Tempo máximo da página de senha (segundos)
                                                <input type="number" id="secPasswordLinkMaxSeconds" min="10" max="3600" value="3600">
                                                <small>Máximo que a página de definição de senha ficará aberta.</small>
                                            </label>
                                        </div>
                                        <div class="system-settings-status" id="securitySettingsStatus">
                                            <span class="material-symbols-outlined">info</span>
                                            <p>Clique em Carregar para consultar os valores atuais.</p>
                                        </div>
                                        <div class="dynamic-form-actions system-settings-actions">
                                            <button type="button" class="btn-secondary" id="btnReloadSecurity">
                                                <span class="material-symbols-outlined">refresh</span>
                                                Carregar
                                            </button>
                                            <button type="submit" class="btn-add-type">
                                                <span class="material-symbols-outlined">save</span>
                                                Salvar Segurança
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </details>
                            <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($isAdmin || $isDeveloper): ?>
                            <?php if (vis_is_on($vis, 'admin_vis_conf_email_ticket')): ?>
                            <?php require __DIR__ . '/includes/partials/admin_email_ticket_panel.php'; ?>
                            <?php endif; ?>
                            <?php if (vis_is_on($vis, 'admin_vis_conf_ip_blacklist')): ?>
                            <?php require __DIR__ . '/includes/partials/admin_ip_blacklist_panel.php'; ?>
                            <?php endif; ?>
                            <?php if (vis_is_on($vis, 'admin_vis_conf_desempenho')): ?>
                            <?php require __DIR__ . '/includes/partials/admin_performance_panel.php'; ?>
                            <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($isDeveloper): ?>
                            <?php if (vis_is_on($vis, 'admin_vis_conf_cadastros')): ?>
                            <?php require __DIR__ . '/includes/partials/admin_technical_catalogs_panel.php'; ?>
                            <?php endif; ?>
                            <?php endif; ?>
                            <?php if (vis_is_on($vis, 'admin_vis_conf_calendario')): ?>
                            <?php require __DIR__ . '/includes/partials/admin_calendar_panel.php'; ?>
                            <?php endif; ?>
                            <?php require __DIR__ . '/includes/partials/admin_panel_visibility.php'; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($isAdmin) require __DIR__ . '/includes/partials/admin_audit_panel.php'; ?>

                <?php if ($isDeveloper) require __DIR__ . '/includes/partials/admin_dynamic_forms_panel.php'; ?>
                <?php if ($isAdmin || $isDeveloper) require __DIR__ . '/includes/partials/admin_automation_panel.php'; ?>

                <!-- ABA USUÁRIOS -->
                <div id="usuarios" class="content-section">
                    <?php require __DIR__ . '/includes/partials/admin_usuarios_panel.php'; ?>
                </div>

                <div id="informacoes" class="content-section"></div>
            </div>

            <div class="admin-panel-actions">
                <button type="button" class="btn-secondary admin-terminal-trigger" id="btnAdminTerminal">
                    <span class="material-symbols-outlined">terminal</span>
                    Terminal
                </button>
            </div>
        </div>

        <!-- MODAL: NOVO TIPO / EDITAR TIPO -->
        <div class="modal-backdrop" id="modalTipoBackdrop" aria-hidden="true"></div>
        <div class="modal" id="modalTipo" role="dialog" aria-modal="true" aria-labelledby="modalTipoTitle" aria-hidden="true">
            <div class="modal-card">
                <div class="modal-header">
                    <div class="modal-title">
                        <span class="material-symbols-outlined">add_circle</span>
                        <h3 id="modalTipoTitle">+Novo tipo</h3>
                    </div>
                    <button class="modal-close" id="modalTipoClose" type="button" aria-label="Fechar">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                <div class="modal-body">
                    <div class="form-row">
                        <label for="tipoNome">Nome do tipo</label>
                        <input id="tipoNome" type="text" placeholder="Ex: Impressora, Acesso, Rede..." autocomplete="off" />
                        <small class="help">Esse nome aparece na etapa 1 do chamado.</small>
                    </div>

                    <div class="form-row">
                        <label for="tipoIcon">Ícone (Material Symbols)</label>
                        <div class="icon-picker">
                            <div class="icon-preview" title="Preview">
                                <span class="material-symbols-outlined" id="tipoIconPreview">help</span>
                            </div>
                            <input id="tipoIcon" type="text" placeholder="Ex: print, wifi, settings..." autocomplete="off" value="help" />
                        </div>

                        <div class="icon-suggestions" id="iconSuggestions">
                            <button type="button" class="chip" data-icon="person">person</button>
                            <button type="button" class="chip" data-icon="wifi">wifi</button>
                            <button type="button" class="chip" data-icon="settings">settings</button>
                            <button type="button" class="chip" data-icon="computer">computer</button>
                            <button type="button" class="chip" data-icon="print">print</button>
                            <button type="button" class="chip" data-icon="dns">dns</button>
                            <button type="button" class="chip" data-icon="security">security</button>
                            <button type="button" class="chip" data-icon="support_agent">support_agent</button>
                            <button type="button" class="chip" data-icon="home">home</button>
                            <button type="button" class="chip" data-icon="work">work</button>
                        </div>
                    </div>

                    <div class="form-row">
                        <label for="tipoColor">Cor do ícone</label>

                        <div class="color-picker">
                            <input id="tipoColor" type="color" value="#6c757d" />
                            <input id="tipoColorText" type="text" value="#6c757d" placeholder="#6c757d" maxlength="7" autocomplete="off" />
                        </div>

                        <small class="help">Essa cor será usada no ícone do tipo de chamado.</small>
                    </div>

                    <div class="form-row">
                        <label for="tipoVisibilityMode">Visibilidade para usuários</label>
                        <select id="tipoVisibilityMode">
                            <option value="all">Todos os usuários</option>
                            <option value="groups">Somente grupos</option>
                            <option value="users">Somente usuários</option>
                            <option value="groups_users">Grupos ou usuários</option>
                        </select>
                        <small class="help">Escolha uma regra de liberação. Grupo e usuário são independentes: quando ambos forem informados, qualquer uma das duas condições libera o tipo.</small>
                    </div>

                    <div class="form-row" id="tipoVisibilityGroupsRow" style="display:none;">
                        <label for="tipoVisibilityGroups">Grupos autorizados</label>
                        <input id="tipoVisibilityGroups" type="text" placeholder="Ex.: GRH, TI, DEV" autocomplete="off" />
                        <small class="help">Compara com o campo Grupo do usuário. Ex.: se informar GRH, usuários com XGRH também acessam.</small>
                    </div>

                    <div class="form-row" id="tipoVisibilityUsersRow" style="display:none;">
                        <label for="tipoVisibilityUsers">Usuários autorizados</label>
                        <textarea id="tipoVisibilityUsers" rows="3" placeholder="Ex.: 12, maria.silva, maria.silva@cohab.mg.gov.br"></textarea>
                        <small class="help">Informe ID, login ou e-mail, separados por vírgula. Este campo libera usuários específicos mesmo sem grupo autorizado.</small>
                    </div>

                    <!-- Seção Catálogo -->
                    <div class="form-section-divider">Catálogo</div>

                    <div class="form-row">
                        <label for="tipoDescription">Descrição</label>
                        <textarea id="tipoDescription" rows="2" placeholder="Descreva brevemente este tipo de chamado..."></textarea>
                        <small class="help">Exibida como dica para o usuário na abertura do chamado.</small>
                    </div>

                    <div class="form-row">
                        <label for="tipoResponsibleGroup">Grupo responsável</label>
                        <input id="tipoResponsibleGroup" type="text" placeholder="Ex: TI, GRH, Infraestrutura" autocomplete="off" />
                        <small class="help">Grupo de TI que atende este tipo por padrão.</small>
                    </div>

                    <div class="form-row">
                        <label for="tipoFormType">Tipo de fluxo</label>
                        <select id="tipoFormType">
                            <option value="standard">Padrão (assunto + descrição)</option>
                            <option value="dynamic">Formulário dinâmico</option>
                            <option value="novo_usuario">Usuário Novo</option>
                        </select>
                        <small class="help">Define qual formulário o usuário preenche ao abrir este tipo.</small>
                    </div>

                    <div class="form-row" id="tipoDynamicFormRow" style="display:none;">
                        <label for="tipoDynamicForm">Formulário dinâmico</label>
                        <select id="tipoDynamicForm">
                            <option value="">Selecione o formulário...</option>
                        </select>
                        <small class="help">Formulário que será exibido ao selecionar este tipo.</small>
                    </div>

                    <div class="form-row">
                        <label class="perf-toggle">
                            <input type="checkbox" id="tipoAllowConfidential" class="perf-toggle-input" checked />
                            <span class="perf-toggle-track"></span>
                            <span class="perf-toggle-label">Permite chamado sigiloso</span>
                        </label>
                        <small class="help">Quando desmarcado, o usuário não pode marcar chamados deste tipo como sigilosos.</small>
                    </div>

                    <!-- Seção de Motivos -->
                    <div class="form-row motivos-section" id="motivosSection">
                        <label>Motivos do tipo</label>
                        <small class="help">Adicione motivos para este tipo. (opcional)</small>
                        <div class="motivos-toolbar">
                            <button class="btn-secondary" id="btnAddMotivoTipo" type="button">
                                <span class="material-symbols-outlined">add</span>
                                Adicionar motivo
                            </button>
                        </div>
                        <div id="motivosTipoList" class="motivos-list"></div>
                    </div>

                    <div class="modal-error" id="modalTipoError" style="display:none;"></div>
                </div>

                <div class="modal-footer">
                    <button class="btn-secondary" id="modalTipoCancel" type="button">-Cancelar-</button>
                    <button class="btn-primary" id="modalTipoSave" type="button">
                        <span class="material-symbols-outlined">save</span>
                        -Tipo Salvar-
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL: MOTIVOS DO TIPO -->
        <div class="modal-backdrop" id="modalMotivosBackdrop" aria-hidden="true"></div>
        <div class="modal" id="modalMotivos" role="dialog" aria-modal="true" aria-labelledby="modalMotivosTitle" aria-hidden="true">
            <div class="modal-card">
                <div class="modal-header">
                    <div class="modal-title">
                        <span class="material-symbols-outlined">format_list_bulleted</span>
                        <h3 id="modalMotivosTitle">Motivos do tipo</h3>
                    </div>
                    <button class="modal-close" id="modalMotivosClose" type="button" aria-label="Fechar">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                <div class="modal-body">
                    <p class="help">Adicione quantos motivos quiser. Motivos vazios não serão salvos.</p>

                    <div class="motivos-toolbar">
                        <button class="btn-secondary" id="btnAddMotivo" type="button">
                            <span class="material-symbols-outlined">add</span>
                            Adicionar motivo
                        </button>
                    </div>

                    <div id="motivosList" class="motivos-list"></div>
                    <div class="modal-error" id="modalMotivosError" style="display:none;"></div>
                </div>

                <div class="modal-footer">
                    <button class="btn-secondary" id="modalMotivosCancel" type="button">Cancelar</button>
                    <button class="btn-primary" id="modalMotivosSave" type="button">
                        <span class="material-symbols-outlined">save</span>
                        Salvar motivos
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL: NOVO CHAMADO PELA T.I -->
        <div class="modal-backdrop" id="modalNovoChamadoBackdrop" aria-hidden="true"></div>
        <div class="modal" id="modalNovoChamado" role="dialog" aria-modal="true" aria-labelledby="modalNovoChamadoTitle" aria-hidden="true">
            <div class="modal-card">
                <div class="modal-header">
                    <div class="modal-title">
                        <span class="material-symbols-outlined">add_task</span>
                        <h3 id="modalNovoChamadoTitle">Novo chamado pela T.I</h3>
                    </div>
                    <button class="modal-close" id="modalNovoChamadoClose" type="button" aria-label="Fechar">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                <div class="modal-body">
                    <div class="form-row">
                        <label for="novoChamadoSolicitanteBusca">Solicitante</label>

                        <div class="autocomplete-wrap">
                            <input
                                id="novoChamadoSolicitanteBusca"
                                type="text"
                                placeholder="Digite nome, usuário ou e-mail"
                                autocomplete="off"
                            />

                            <input type="hidden" id="novoChamadoSolicitante" value="" />

                            <div class="autocomplete-results" id="novoChamadoSolicitanteResultados" style="display:none;"></div>
                        </div>

                        <small class="help">Comece digitando para buscar usuários existentes.</small>
                    </div>

                    <div class="form-row">
                        <label for="novoChamadoTipo">Tipo do chamado</label>
                        <select id="novoChamadoTipo">
                            <option value="">Selecione o tipo</option>
                        </select>
                    </div>

                    <div class="form-row">
                        <label for="novoChamadoMotivo">Motivo</label>
                        <select id="novoChamadoMotivo">
                            <option value="">Selecione o motivo</option>
                        </select>
                    </div>

                    <div class="form-row">
                        <label for="novoChamadoTitulo">Título</label>
                        <input id="novoChamadoTitulo" type="text" placeholder="Digite o título do chamado" />
                    </div>

                    <div class="form-row">
                        <label for="novoChamadoDescricao">Descrição</label>
                        <textarea id="novoChamadoDescricao" rows="5" placeholder="Descreva o problema ou solicitação"></textarea>
                    </div>

                    <div class="form-row">
                        <label for="novoChamadoPrioridade">Prioridade</label>
                        <select id="novoChamadoPrioridade">
                            <option value="baixa">Baixa</option>
                            <option value="media" selected>Média</option>
                            <option value="alta">Alta</option>
                        </select>
                    </div>

                    <div class="form-row">
                        <label for="novoChamadoTecnico">Técnico responsável</label>
                        <select id="novoChamadoTecnico">
                            <option value="">Selecionar depois</option>
                        </select>
                    </div>

                    <div class="modal-error" id="modalNovoChamadoError" style="display:none;"></div>
                </div>

                <div class="modal-footer">
                    <button class="btn-secondary" id="modalNovoChamadoCancel" type="button">Cancelar</button>
                    <button class="btn-primary" id="modalNovoChamadoSave" type="button">
                        <span class="material-symbols-outlined">save</span>
                        Criar chamado
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL: NOVO AVISO -->
        <div class="modal-backdrop" id="modalAvisoBackdrop" aria-hidden="true"></div>
        <div class="modal" id="modalAviso" role="dialog" aria-modal="true" aria-labelledby="modalAvisoTitle" aria-hidden="true">
            <div class="modal-card">
                <div class="modal-header">
                    <div class="modal-title">
                        <span class="material-symbols-outlined">campaign</span>
                        <h3 id="modalAvisoTitle">Novo aviso</h3>
                    </div>
                    <button class="modal-close" id="modalAvisoClose" type="button" aria-label="Fechar">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                <div class="modal-body">
                    <div class="form-row">
                        <label for="avisoTipo">Tipo</label>
                        <select id="avisoTipo">
                            <option value="global">Sistema</option>
                            <option value="admin">Usuário</option>
                            <option value="ticket">Chamado</option>
                            <option value="access">Acesso</option>
                        </select>
                    </div>

                    <div class="form-row">
                        <label for="avisoDestino">Destino</label>
                        <select id="avisoDestino">
                            <option value="all">Todos os usuários</option>
                            <option value="admins">Somente admins</option>
                            <option value="user">Usuário específico</option>
                        </select>
                    </div>

                    <div class="form-row" id="avisoUsuarioRow" style="display:none;">
                        <label for="avisoUsuarioId">ID do usuário</label>
                        <input id="avisoUsuarioId" type="number" placeholder="Digite o ID do usuário" min="1">
                        <small class="help">Use esse campo só quando o destino for usuário específico.</small>
                    </div>

                    <div class="form-row">
                        <label for="avisoTitulo">Título</label>
                        <input id="avisoTitulo" type="text" placeholder="Ex: Manutenção programada">
                    </div>

                    <div class="form-row">
                        <label for="avisoMensagem">Mensagem</label>
                        <textarea id="avisoMensagem" rows="5" placeholder="Digite a mensagem do aviso..."></textarea>
                    </div>

                    <div class="form-row">
                        <label for="avisoImagem">Imagem do aviso (opcional)</label>
                        <input
                            id="avisoImagem"
                            name="imagem"
                            type="file"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        >
                        <small class="help">Formatos permitidos: JPG, JPEG, PNG e WEBP. Tamanho máximo recomendado: 5MB.</small>
                    </div>

                    <div class="form-row" id="avisoImagemPreviewWrap" style="display:none;">
                        <label>Pré-visualização</label>
                        <div class="aviso-imagem-preview-box">
                            <img
                                id="avisoImagemPreview"
                                src=""
                                alt="Pré-visualização da imagem do aviso"
                                style="max-width: 240px; max-height: 240px; border-radius: 10px; border: 1px solid #ddd; object-fit: cover;"
                            />
                        </div>
                    </div>

                    <div class="modal-error" id="modalAvisoError" style="display:none;"></div>
                </div>

                <div class="modal-footer">
                    <button class="btn-secondary" id="modalAvisoCancel" type="button">Cancelar</button>
                    <button class="btn-primary" id="modalAvisoSave" type="button">
                        <span class="material-symbols-outlined">save</span>
                        Enviar aviso
                    </button>
                </div>
            </div>
        </div>
    </main>
        <!-- MODAL CONFIRMAR EXCLUSÃO -->
    <div class="modal-backdrop" id="modalDeleteBackdrop" aria-hidden="true"></div>

    <div class="modal" id="modalDelete" role="dialog" aria-modal="true" aria-labelledby="modalDeleteTitle" aria-hidden="true">
        <div class="modal-card modal-delete-card">
            <div class="modal-header modal-delete-header">
                <div class="modal-title">
                    <span class="material-symbols-outlined delete-icon">warning</span>
                    <h3 id="modalDeleteTitle">Excluir chamado</h3>
                </div>

                <button class="modal-close" id="modalDeleteClose" type="button" aria-label="Fechar">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>

            <div class="modal-body modal-delete-body">
                <p id="modalDeleteText">
                    Tem certeza que deseja excluir este chamado?
                </p>
                <small>Essa ação não poderá ser desfeita.</small>
            </div>

            <div class="modal-footer modal-delete-footer">
                <button class="btn-secondary" id="modalDeleteCancel" type="button">
                    <span class="material-symbols-outlined">close</span>
                    Cancelar
                </button>

                <button class="btn-danger-solid" id="modalDeleteConfirm" type="button">
                    <span class="material-symbols-outlined">delete</span>
                    Excluir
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

    <!-- Modal: Novo/Editar Acesso Usuário Novo -->
    <div id="modalAcessoOverlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.45);z-index:10000;align-items:center;justify-content:center;">
        <div style="background:#fff;border-radius:16px;width:460px;max-width:95vw;padding:28px;box-shadow:0 16px 48px rgba(0,0,0,0.2);">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
                <h3 id="modalAcessoTitle" style="font-size:16px;font-weight:700;color:#111827;">Novo acesso</h3>
                <button id="modalAcessoClose" type="button" style="background:#f3f4f6;border:none;width:34px;height:34px;border-radius:8px;cursor:pointer;font-size:18px;">×</button>
            </div>
            <div style="display:flex;flex-direction:column;gap:14px;">
                <input type="hidden" id="acessoEditId">
                <div>
                    <label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:5px;">Nome do acesso *</label>
                    <input type="text" id="acessoNomeInput" placeholder="Ex: TOTVS, SEI, SharePoint..." style="width:100%;border:1.5px solid #d1d5db;border-radius:10px;padding:10px 14px;font-size:13px;font-family:Poppins,sans-serif;outline:none;">
                </div>
                <div>
                    <label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:5px;">Ordem de exibição</label>
                    <input type="number" id="acessoOrdemInput" value="0" min="0" style="width:100%;border:1.5px solid #d1d5db;border-radius:10px;padding:10px 14px;font-size:13px;font-family:Poppins,sans-serif;outline:none;">
                </div>
                <div style="display:flex;gap:20px;align-items:center;">
                    <label class="perf-toggle">
                        <input type="checkbox" id="acessoExigePerfilInput" class="perf-toggle-input">
                        <span class="perf-toggle-track"></span>
                        <span class="perf-toggle-label">Exige perfil específico</span>
                    </label>
                    <label class="perf-toggle">
                        <input type="checkbox" id="acessoAtivoInput" class="perf-toggle-input" checked>
                        <span class="perf-toggle-track"></span>
                        <span class="perf-toggle-label">Ativo</span>
                    </label>
                </div>
            </div>
            <div style="display:flex;gap:10px;margin-top:22px;justify-content:flex-end;">
                <button id="modalAcessoCancelar" type="button" style="padding:9px 20px;border:1.5px solid #e5e7eb;border-radius:8px;background:#fff;cursor:pointer;font-size:13px;font-weight:600;">Cancelar</button>
                <button id="modalAcessoSalvar" type="button" style="padding:9px 20px;border:none;border-radius:8px;background:var(--custom-gradient,linear-gradient(135deg,#10b981,#059669));color:#fff;cursor:pointer;font-size:13px;font-weight:600;">Salvar</button>
            </div>
        </div>
    </div>

    <div id="adminTerminal" class="admin-terminal" style="display:none;" aria-hidden="true">
        <div class="terminal-box" role="dialog" aria-modal="true" aria-labelledby="terminalTitle">
            <div class="terminal-header">
                <div>
                    <span class="material-symbols-outlined">terminal</span>
                    <strong id="terminalTitle">Admin Terminal</strong>
                    <small>Ctrl + Alt + T</small>
                </div>

                <button id="terminalClose" type="button" aria-label="Fechar terminal">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>

            <div id="terminalOutput" class="terminal-output">
                <div>Console administrativo iniciado.</div>
                <div>Digite: help</div>
            </div>

            <label class="terminal-input-row" for="terminalInput">
                <span>admin@<?= strtolower(htmlspecialchars(isset($_SESSION['user_name']) ? $_SESSION['user_name'] : 'admin', ENT_QUOTES, 'UTF-8')) ?>:~$</span>
                <input
                    id="terminalInput"
                    class="terminal-input"
                    placeholder="Digite um comando"
                    autocomplete="off"
                >
            </label>
        </div>
    </div>

    <script>
        window.CSRF_TOKEN = <?= json_encode($_SESSION['csrf_token']) ?>;
    </script>
    <script>
    (function () {
        const terminal = document.getElementById("adminTerminal");
        const terminalInput = document.getElementById("terminalInput");
        const terminalOutput = document.getElementById("terminalOutput");
        const terminalClose = document.getElementById("terminalClose");
        const terminalButton = document.getElementById("btnAdminTerminal");
        const terminalUser = <?= json_encode(strtolower(isset($_SESSION['user_name']) ? $_SESSION['user_name'] : 'admin')) ?>;

        function escapeHtml(value) {
            return String(value)
                .replace(/&/g, "&amp;")
                .replace(/</g, "&lt;")
                .replace(/>/g, "&gt;")
                .replace(/"/g, "&quot;")
                .replace(/'/g, "&#039;");
        }

        function openTerminal() {
            if (!terminal || !terminalInput) return;
            terminal.style.display = "flex";
            terminal.setAttribute("aria-hidden", "false");
            setTimeout(function () {
                terminalInput.focus();
            }, 0);
        }

        function closeTerminal() {
            if (!terminal) return;
            terminal.style.display = "none";
            terminal.setAttribute("aria-hidden", "true");
        }

        function appendOutput(html) {
            if (!terminalOutput) return;
            terminalOutput.insertAdjacentHTML("beforeend", html);
            terminalOutput.scrollTop = terminalOutput.scrollHeight;
        }

        terminalButton?.addEventListener("click", openTerminal);
        terminalClose?.addEventListener("click", closeTerminal);

        terminal?.addEventListener("click", function (event) {
            if (event.target === terminal) {
                closeTerminal();
            }
        });

        document.addEventListener("keydown", function (event) {
            if (event.ctrlKey && event.altKey && event.key.toLowerCase() === "t") {
                event.preventDefault();
                openTerminal();
                return;
            }

            if (event.key === "Escape" && terminal?.style.display === "flex") {
                closeTerminal();
            }
        });

        terminalInput?.addEventListener("keydown", async function (event) {
            if (event.key !== "Enter") return;

            const command = this.value.trim();
            if (!command) return;

            appendOutput(`<div><b>admin@${escapeHtml(terminalUser)}:~$</b> ${escapeHtml(command)}</div>`);
            this.value = "";

            if (command.toLowerCase() === "clear") {
                terminalOutput.innerHTML = "";
                return;
            }

            try {
                const response = await fetch("includes/api/admin/api_admin_terminal.php", {
                    method: "POST",
                    credentials: "same-origin",
                    headers: {
                        "Content-Type": "application/json"
                    },
                    body: JSON.stringify({
                        command: command,
                        csrf_token: window.CSRF_TOKEN || ""
                    })
                });

                const responseText = await response.text();
                let data;

                try {
                    data = JSON.parse(responseText);
                } catch (jsonError) {
                    appendOutput(`
                        <div class="terminal-error">
                            A API retornou uma resposta inválida.
                            <pre>${escapeHtml(responseText)}</pre>
                        </div>
                    `);
                    return;
                }

                appendOutput(`
                    <div class="${data.success ? "terminal-success" : "terminal-error"}">
                        ${data.message || "Sem retorno."}
                    </div>
                `);
            } catch (error) {
                appendOutput(`
                    <div class="terminal-error">
                        Erro JS:<br><br>${escapeHtml(error.message || error)}
                    </div>
                `);
            }
        });
    })();
    </script>
    <?php perf_inject_poll_js($_perfConn, 'admin'); ?>
    <script src="includes/js/toast.js?v=<?= ver('includes/js/toast.js') ?>"></script>
    <script src="includes/js/notify-badge.js?v=<?= ver('includes/js/notify-badge.js') ?>"></script>
    <script src="includes/js/admin.js?v=<?= ver('includes/js/admin.js') ?>"></script>
    <script src="includes/js/admin_audit.js?v=<?= ver('includes/js/admin_audit.js') ?>"></script>
    <script src="includes/js/admin_sla.js?v=<?= ver('includes/js/admin_sla.js') ?>"></script>
    <script src="includes/js/admin_server_check.js?v=<?= ver('includes/js/admin_server_check.js') ?>"></script>
    <script src="includes/js/admin_dynamic_forms.js?v=<?= ver('includes/js/admin_dynamic_forms.js') ?>"></script>
    <script src="includes/js/admin_scheduled_tasks.js?v=<?= ver('includes/js/admin_scheduled_tasks.js') ?>"></script>
    <script src="includes/js/admin_automation.js?v=<?= ver('includes/js/admin_automation.js') ?>"></script>
    <script src="includes/js/admin_contratos_envio.js?v=<?= ver('includes/js/admin_contratos_envio.js') ?>"></script>
    <script src="includes/js/admin_usuarios_envio.js?v=<?= ver('includes/js/admin_usuarios_envio.js') ?>"></script>
    <script src="includes/js/admin_panel_visibility.js?v=<?= ver('includes/js/admin_panel_visibility.js') ?>"></script>
    <script>
    let ticketFecharAtual = null;

    function confirmarFechamento(ticketId, atendenteId) {
        if (!atendenteId || Number(atendenteId) <= 0) {
            if (window.adminToast) {
                window.adminToast("Não é possível fechar o chamado enquanto ninguém tiver assumido o atendimento.", "info");
            }
            return;
        }

        ticketFecharAtual = ticketId;

        const overlay = document.getElementById("modalFecharOverlay");
        if (overlay) {
            overlay.style.display = "flex";
        }
    }

    function fecharModalFechamento() {
        const overlay = document.getElementById("modalFecharOverlay");
        if (overlay) {
            overlay.style.display = "none";
        }
        ticketFecharAtual = null;
    }

    document.addEventListener("DOMContentLoaded", function () {
        const modalFecharOverlay = document.getElementById("modalFecharOverlay");
        const modalFecharClose = document.getElementById("modalFecharClose");
        const modalFecharCancelar = document.getElementById("modalFecharCancelar");
        const modalFecharConfirmar = document.getElementById("modalFecharConfirmar");

        if (modalFecharClose) {
            modalFecharClose.addEventListener("click", fecharModalFechamento);
        }

        if (modalFecharCancelar) {
            modalFecharCancelar.addEventListener("click", fecharModalFechamento);
        }

        if (modalFecharOverlay) {
            modalFecharOverlay.addEventListener("click", function (e) {
                if (e.target === modalFecharOverlay) {
                    fecharModalFechamento();
                }
            });
        }

        if (modalFecharConfirmar) {
            modalFecharConfirmar.addEventListener("click", function () {
                if (!ticketFecharAtual) return;

                fecharModalFechamento();

                // reaproveita sua função atual
                mudarStatus("fechado", ticketFecharAtual);
            });
        }
    });
</script>
    <script>
    /* ===== ABRIR PRIMEIRO ACCORDION DE CONFIGURAÇÕES DO SISTEMA ===== */
    (function () {
        function openFirstVisibleAccordion() {
            const section = document.getElementById('configuracoesSistema');
            if (!section) return;
            const accordions = section.querySelectorAll('.server-accordion-list > .server-accordion, .server-accordion');
            for (var i = 0; i < accordions.length; i++) {
                var acc = accordions[i];
                if (acc.offsetParent !== null && !acc.open) {
                    acc.open = true;
                    break;
                }
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', openFirstVisibleAccordion);
        } else {
            openFirstVisibleAccordion();
        }

        // Se o usuário navegar diretamente para #configuracoesSistema, reavalia
        window.addEventListener('hashchange', openFirstVisibleAccordion);
    })();
    </script>
    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>

    <script>
    /* ===== ACESSOS USUÁRIO NOVO - CRUD ===== */
    (function () {
        var API = 'includes/api/usuarios/novo_usuario_acessos.php';
        var modalOverlay = document.getElementById('modalAcessoOverlay');
        var btnNovo = document.getElementById('btnNovoAcesso');
        var btnClose = document.getElementById('modalAcessoClose');
        var btnCancelar = document.getElementById('modalAcessoCancelar');
        var btnSalvar = document.getElementById('modalAcessoSalvar');
        var tableBody = document.getElementById('acessosNuTableBody');

        function openModal(acesso) {
            document.getElementById('modalAcessoTitle').textContent = acesso ? 'Editar acesso' : 'Novo acesso';
            document.getElementById('acessoEditId').value = acesso ? acesso.id : '';
            document.getElementById('acessoNomeInput').value = acesso ? acesso.nome : '';
            document.getElementById('acessoOrdemInput').value = acesso ? acesso.ordem : 0;
            document.getElementById('acessoExigePerfilInput').checked = acesso ? !!parseInt(acesso.exige_perfil) : false;
            document.getElementById('acessoAtivoInput').checked = acesso ? !!parseInt(acesso.ativo) : true;
            modalOverlay.style.display = 'flex';
            document.getElementById('acessoNomeInput').focus();
        }

        function closeModal() { modalOverlay.style.display = 'none'; }

        if (btnNovo) btnNovo.addEventListener('click', function() { openModal(null); });
        if (btnClose) btnClose.addEventListener('click', closeModal);
        if (btnCancelar) btnCancelar.addEventListener('click', closeModal);
        modalOverlay?.addEventListener('click', function(e) { if (e.target === modalOverlay) closeModal(); });

        function loadAcessos() {
            if (!tableBody) return;
            fetch(API)
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data.ok || !data.data.length) {
                        tableBody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:#9ca3af;padding:20px;">Nenhum acesso cadastrado ainda.</td></tr>';
                        return;
                    }
                    tableBody.innerHTML = data.data.map(function(a) {
                        return '<tr>' +
                            '<td><strong>' + escHtml(a.nome) + '</strong></td>' +
                            '<td>' + (parseInt(a.exige_perfil) ? '<span style="color:var(--custom-primary,#10b981);font-weight:600;">Sim</span>' : '<span style="color:#9ca3af;">Não</span>') + '</td>' +
                            '<td>' + (parseInt(a.ativo) ? '<span style="color:#16a34a;font-weight:600;">Sim</span>' : '<span style="color:#dc2626;">Não</span>') + '</td>' +
                            '<td>' + escHtml(String(a.ordem)) + '</td>' +
                            '<td style="white-space:nowrap;">' +
                                '<button class="btn-editar-acesso" data-id="' + a.id + '" data-acesso=\'' + JSON.stringify(a).replace(/'/g,"&#39;") + '\' style="background:var(--custom-primary-soft,#ecfdf5);border:none;color:var(--custom-primary,#10b981);padding:5px 12px;border-radius:6px;cursor:pointer;font-size:12px;font-weight:600;margin-right:6px;">Editar</button>' +
                                '<button class="btn-excluir-acesso" data-id="' + a.id + '" style="background:#fef2f2;border:none;color:#dc2626;padding:5px 12px;border-radius:6px;cursor:pointer;font-size:12px;font-weight:600;">Excluir</button>' +
                            '</td>' +
                        '</tr>';
                    }).join('');

                    tableBody.querySelectorAll('.btn-editar-acesso').forEach(function(btn) {
                        btn.addEventListener('click', function() {
                            openModal(JSON.parse(this.dataset.acesso));
                        });
                    });
                    tableBody.querySelectorAll('.btn-excluir-acesso').forEach(function(btn) {
                        btn.addEventListener('click', async function() {
                            var id = this.dataset.id;
                            var confirmed = await (window.adminConfirm ? window.adminConfirm({
                                icon: 'delete',
                                title: 'Excluir acesso',
                                message: 'Excluir este acesso do formulário de usuário novo?',
                                detail: 'A opção deixa de aparecer para novos cadastros vinculados a este fluxo.',
                                confirmText: 'Excluir'
                            }) : Promise.resolve(false));
                            if (!confirmed) return;
                            fetch(API, { method: 'DELETE', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.CSRF_TOKEN || ''}, body: JSON.stringify({ id: parseInt(id), csrf_token: window.CSRF_TOKEN || '' }) })
                                .then(function(r) { return r.json(); })
                                .then(function(d) { if (d.ok) loadAcessos(); else if (window.adminToast) window.adminToast('Erro: ' + d.error, 'error'); });
                        });
                    });
                })
                .catch(function() { tableBody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:#dc2626;">Erro ao carregar acessos.</td></tr>'; });
        }

        if (btnSalvar) {
            btnSalvar.addEventListener('click', function() {
                var id = document.getElementById('acessoEditId').value;
                var nome = document.getElementById('acessoNomeInput').value.trim();
                if (!nome) { if (window.adminToast) window.adminToast('O nome é obrigatório.', 'info'); return; }
                var payload = {
                    nome: nome,
                    exige_perfil: document.getElementById('acessoExigePerfilInput').checked ? 1 : 0,
                    ativo: document.getElementById('acessoAtivoInput').checked ? 1 : 0,
                    ordem: parseInt(document.getElementById('acessoOrdemInput').value) || 0
                };
                var method = id ? 'PUT' : 'POST';
                if (id) payload.id = parseInt(id);
                payload.csrf_token = window.CSRF_TOKEN || '';
                fetch(API, { method: method, headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.CSRF_TOKEN || ''}, body: JSON.stringify(payload) })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.ok) { closeModal(); loadAcessos(); }
                        else if (window.adminToast) window.adminToast('Erro: ' + d.error, 'error');
                    });
            });
        }

        function escHtml(str) {
            return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }

        // Load when subtab is opened
        document.querySelectorAll('.chamados-subtab[data-subtab="usuarioNovoAcessos"]').forEach(function(btn) {
            btn.addEventListener('click', function() { setTimeout(loadAcessos, 50); });
        });
    })();
    </script>

</body>
</html>
