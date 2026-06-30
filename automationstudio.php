<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/classes/AutomationStudioRepository.php';

$db = new Database();
$conn = $db->getConnection();
$repo = $conn instanceof PDO ? new AutomationStudioRepository($conn) : null;
$schemaReady = $repo ? $repo->schemaReady() : false;
$userId = (int)($_SESSION['user_id'] ?? 0);
$userNome = $_SESSION['user_name'] ?? 'Usuario';
$userCargo = $_SESSION['user_cargo'] ?? '';
$userNivel = $_SESSION['user_level'] ?? ($_SESSION['user_nivel'] ?? 'usuario');
$userFoto = 'includes/logos/profile-img.png';
if ($conn instanceof PDO && $userId > 0) {
    try {
        $st = $conn->prepare('SELECT nome, cargo, nivel, foto FROM usuarios WHERE id = :id LIMIT 1');
        $st->execute([':id' => $userId]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if ($u) { $userNome = $u['nome'] ?: $userNome; $userCargo = $u['cargo'] ?: $userCargo; $userNivel = $u['nivel'] ?: $userNivel; $userFoto = !empty($u['foto']) ? $u['foto'] : $userFoto; }
    } catch (Throwable $e) {}
}
$csrf = security_csrf_token();
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Automa&ccedil;&atilde;o Studio</title>
    <link rel="stylesheet" href="includes/css/material-icons-local.css">
    <link rel="stylesheet" href="includes/css/material-symbols-local.css">
    <link rel="stylesheet" href="includes/css/custom-fonts.css">
    <link rel="stylesheet" href="includes/css/custom-colors.css">
    <link rel="stylesheet" href="includes/css/app.css">
    <link rel="stylesheet" href="includes/css/page-header.css">
    <link rel="stylesheet" href="includes/css/automationstudio.css">
    <script>window.CSRF_TOKEN = <?= json_encode($csrf) ?>; window.AUTOMATION_SCHEMA_READY = <?= $schemaReady ? 'true' : 'false' ?>;</script>
    <script src="includes/js/sidebar.js" defer></script>
    <script src="includes/js/automationstudio.js" defer></script>
</head>
<body>
<script>
(function() {
    document.documentElement.setAttribute('data-as-theme', 'light');
    document.body.classList.remove('as-theme-dark');
    document.body.classList.add('as-theme-light');
})();
</script>
<?php $basePath = ''; require_once __DIR__ . '/includes/components/sidebar.php'; ?>
<main class="automationstudio-page">
    <section class="page-header automationstudio-header">
        <div><span class="automationstudio-eyebrow">Opera&ccedil;&atilde;o interna</span><h1>Automa&ccedil;&atilde;o Studio</h1><p>Fluxos visuais com n&oacute;s arrast&aacute;veis para chamados, AD, Linux e APIs internas com auditoria e mascaramento.</p></div>
        <div class="automationstudio-actions"><button type="button" class="as-btn as-btn-secondary" data-action="refresh"><span class="material-icons">refresh</span>Atualizar</button><button type="button" class="as-btn as-btn-primary" data-action="new-flow"><span class="material-icons">add</span>Novo fluxo</button></div>
    </section>
    <?php if (!$schemaReady): ?><section class="as-alert as-alert-warning"><span class="material-icons">database</span><div><strong>Migration pendente</strong><p>Aplique <code>database/migrations/20260625_automationstudio.sql</code> no banco local para ativar o modulo.</p></div></section><?php endif; ?>
    <nav class="as-tabs" aria-label="Automa&ccedil;&atilde;o Studio"><button class="as-tab active" data-tab="dashboard"><span class="material-icons">dashboard</span>Dashboard</button><button class="as-tab" data-tab="connections"><span class="material-icons">vpn_key</span>Conex&otilde;es</button><button class="as-tab" data-tab="blocks"><span class="material-icons">category</span>Blocos</button><button class="as-tab" data-tab="flows"><span class="material-icons">account_tree</span>Fluxos</button><button class="as-tab" data-tab="executions"><span class="material-icons">history</span>Execu&ccedil;&otilde;es</button></nav>
    <section class="as-panel active" id="as-dashboard"></section>
    <section class="as-panel" id="as-connections"></section>
    <section class="as-panel" id="as-blocks"></section>
    <section class="as-panel" id="as-flows"><div class="as-studio-shell"><aside class="as-flow-list"><div class="as-section-title as-flow-title"><span class="as-rail-label"><span class="material-symbols-outlined">account_tree</span>Fluxos</span><button type="button" class="as-rail-toggle" data-action="toggle-flows" title="Recolher lista de fluxos"><span class="material-symbols-outlined">chevron_left</span></button></div><div id="as-flow-list"></div></aside><section class="as-editor"><div class="as-editor-toolbar"><input type="hidden" id="as-flow-id" value="0"><input id="as-flow-name" type="text" placeholder="Nome do fluxo" value="Troca de senha AD"><button type="button" class="as-icon-btn" title="Salvar rascunho" data-action="save-flow"><span class="material-icons">save</span></button><button type="button" class="as-icon-btn" title="Validar" data-action="validate-flow"><span class="material-icons">rule</span></button><button type="button" class="as-icon-btn" title="Publicar" data-action="publish-flow"><span class="material-icons">publish</span></button><button type="button" class="as-icon-btn" title="Importar fluxo JSON" data-action="import-flow"><span class="material-symbols-outlined">upload_file</span></button><input id="as-flow-import" type="file" accept="application/json,.json" hidden><button type="button" class="as-icon-btn" title="Executar teste" data-action="execute-flow"><span class="material-icons">play_arrow</span></button><button type="button" class="as-icon-btn" title="Desfazer" data-action="undo-flow"><span class="material-symbols-outlined">undo</span></button><button type="button" class="as-icon-btn" title="Refazer" data-action="redo-flow"><span class="material-symbols-outlined">redo</span></button><button type="button" class="as-icon-btn" title="Organizar layout" data-action="auto-layout"><span class="material-symbols-outlined">schema</span></button><button type="button" class="as-icon-btn" title="Duplicar selecao" data-action="duplicate-node"><span class="material-symbols-outlined">content_copy</span></button><button type="button" class="as-icon-btn" title="Exportar JSON" data-action="export-flow"><span class="material-symbols-outlined">download</span></button><button type="button" class="as-icon-btn" title="Ajustar visao" data-action="fit-workflow"><span class="material-symbols-outlined">fit_screen</span></button><div class="as-zoom-control" title="Zoom do workflow">
    <span class="material-symbols-outlined">search</span>
    <button type="button" class="as-zoom-btn" data-action="zoom-out" title="Diminuir zoom"><span class="material-symbols-outlined">remove</span></button>
    <input id="as-zoom-input" type="range" min="45" max="180" value="100" step="5" aria-label="Zoom do workflow">
    <output id="as-zoom-label">100%</output>
    <button type="button" class="as-zoom-btn" data-action="zoom-in" title="Aumentar zoom"><span class="material-symbols-outlined">add</span></button>
    <button type="button" class="as-zoom-btn" data-action="zoom-reset" title="Restaurar zoom"><span class="material-symbols-outlined">center_focus_strong</span></button>
</div></div><div id="as-workflow-status" class="as-workflow-status"></div><div class="as-canvas-wrap"><aside class="as-catalog" id="as-catalog"></aside><div class="as-canvas" id="as-canvas"></div><aside class="as-properties"><div class="as-section-title as-properties-title"><span class="as-rail-label"><span class="material-symbols-outlined">tune</span>Propriedades</span><button type="button" class="as-rail-toggle as-properties-toggle" data-action="toggle-properties" title="Recolher propriedades"><span class="material-symbols-outlined">chevron_right</span></button></div><div id="as-node-empty" class="as-empty">Selecione um n&oacute;.</div><div id="as-node-form" hidden><label>Tipo<input id="as-node-type" type="text" readonly></label><label>Configura&ccedil;&atilde;o JSON<textarea id="as-node-config" rows="12"></textarea></label><div id="as-selection-info" class="as-selection-info">Ctrl+clique seleciona v&aacute;rios; Ctrl+A seleciona todos.</div><div id="as-node-status" class="as-node-state is-active"><span class="material-symbols-outlined">check_circle</span>N&oacute; habilitado</div><div id="as-node-execution" class="as-node-execution"></div><div class="as-node-actions"><button type="button" class="as-btn as-btn-secondary" data-action="execute-selected-node"><span class="material-symbols-outlined">play_circle</span>Executar n&oacute;</button><button type="button" class="as-btn as-btn-secondary" data-action="apply-node"><span class="material-symbols-outlined">done</span>Aplicar</button><button type="button" class="as-btn as-btn-warning" id="as-node-toggle" data-action="toggle-node-disabled"><span class="material-symbols-outlined">toggle_off</span>Desabilitar n&oacute;</button><button type="button" class="as-btn as-btn-danger" data-action="delete-node"><span class="material-symbols-outlined">delete</span>Apagar n&oacute;</button></div></div><div class="as-validation" id="as-validation"></div></aside></div></section></div></section>
    <section class="as-panel" id="as-executions"></section>
</main>
</body>
</html>