<?php
declare(strict_types=1);

if (!isset($vis) || !is_array($vis)) {
    $vis = [];
}

if (!function_exists('vis_is_on')) {
    function vis_is_on(array $vis, string $key): bool
    {
        return ($vis[$key] ?? '1') === '1';
    }
}

$cards = [
    ['key' => 'admin_vis_card_chamados',             'label' => 'Chamados',                    'icon' => 'confirmation_number'],
    ['key' => 'admin_vis_card_avisos',                'label' => 'Avisos',                      'icon' => 'campaign'],
    ['key' => 'admin_vis_card_tarefas',               'label' => 'Agendamento de Tarefas',      'icon' => 'event_repeat'],
    ['key' => 'admin_vis_card_auditoria',             'label' => 'Auditoria',                   'icon' => 'manage_search'],
    ['key' => 'admin_vis_card_gestao_conhecimento',   'label' => 'Gestão do Conhecimento',      'icon' => 'school'],
    ['key' => 'admin_vis_card_check_servidor',        'label' => 'Check Servidor',              'icon' => 'health_and_safety'],
    ['key' => 'admin_vis_card_automacao',             'label' => 'Automação',                   'icon' => 'settings_ethernet'],
    ['key' => 'admin_vis_card_automacao_studio',      'label' => 'Automação Studio',            'icon' => 'account_tree'],
    ['key' => 'admin_vis_card_formularios',           'label' => 'Formulários Dinâmicos',       'icon' => 'dynamic_form'],
    ['key' => 'admin_vis_card_usuarios',              'label' => 'Usuários',                    'icon' => 'groups'],
    ['key' => 'admin_vis_card_informacoes',           'label' => 'Informações',                 'icon' => 'info'],
];

$chamadosSubtabs = [
    ['key' => 'admin_vis_cham_tipos',         'label' => 'Tipos de chamados',  'icon' => 'category'],
    ['key' => 'admin_vis_cham_atribuir',      'label' => 'Atribuir chamado',   'icon' => 'assignment_ind'],
    ['key' => 'admin_vis_cham_sla',           'label' => 'SLA',                'icon' => 'timer'],
    ['key' => 'admin_vis_cham_usuario_novo',  'label' => 'Usuário Novo',       'icon' => 'person_add'],
    ['key' => 'admin_vis_cham_templates',     'label' => 'Respostas Rápidas',  'icon' => 'quickreply'],
    ['key' => 'admin_vis_cham_workflow',      'label' => 'Workflow',           'icon' => 'swap_horiz'],
];

$confSubs = [
    ['key' => 'admin_vis_conf_sessao',        'label' => 'Sessão, ambiente e diagnóstico',    'icon' => 'timer'],
    ['key' => 'admin_vis_conf_smtp',          'label' => 'E-mail (SMTP)',                      'icon' => 'email'],
    ['key' => 'admin_vis_conf_seguranca',     'label' => 'Segurança e política de senha',      'icon' => 'lock'],
    ['key' => 'admin_vis_conf_email_ticket',  'label' => 'Configurações de Envio de E-mail',   'icon' => 'mail'],
    ['key' => 'admin_vis_conf_ip_blacklist',  'label' => 'IP Blacklist',                       'icon' => 'block'],
    ['key' => 'admin_vis_conf_desempenho',    'label' => 'Desempenho',                         'icon' => 'speed'],
    ['key' => 'admin_vis_conf_performance',   'label' => 'Performance & Monitoramento',         'icon' => 'monitoring'],
    ['key' => 'admin_vis_conf_cadastros',     'label' => 'Cadastros técnicos',                  'icon' => 'inventory_2'],
    ['key' => 'admin_vis_conf_calendario',    'label' => 'Calendário operacional',              'icon' => 'calendar_month'],
];
?>

<details class="server-accordion" id="accordionPanelVisibility">
    <summary>
        <span class="material-symbols-outlined">visibility</span>
        <div>
            <strong>Visibilidade do Painel</strong>
            <small>Habilitar ou desabilitar cards, seções e sub-funcionalidades do Painel de Administração.</small>
        </div>
    </summary>
    <div class="server-accordion-body">
        <div class="vis-panel" id="visPanel">
            <div class="vis-panel-status" id="visPanelStatus">
                <span class="material-symbols-outlined">info</span>
                <p>Alterne os interruptores para ocultar ou exibir itens do painel administrativo.</p>
            </div>

            <div class="vis-panel-group">
                <h4 class="vis-panel-group-title">
                    <span class="material-symbols-outlined">dashboard</span>
                    Cards do Grid Principal
                </h4>
                <p class="vis-panel-group-desc">Itens exibidos na grade inicial do Painel de Administração.</p>
                <div class="vis-panel-toggles">
                    <?php foreach ($cards as $item): ?>
                    <label class="vis-toggle-row" data-key="<?= e($item['key']) ?>">
                        <span class="material-symbols-outlined vis-toggle-icon"><?= e($item['icon']) ?></span>
                        <span class="vis-toggle-label"><?= e($item['label']) ?></span>
                        <input type="checkbox" class="vis-toggle-input" data-key="<?= e($item['key']) ?>" <?= vis_is_on($vis, $item['key']) ? 'checked' : '' ?>>
                        <span class="vis-toggle-track"></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="vis-panel-group">
                <h4 class="vis-panel-group-title">
                    <span class="material-symbols-outlined">tab</span>
                    Sub-aba de Chamados
                </h4>
                <p class="vis-panel-group-desc">Abas internas da seção de Chamados.</p>
                <div class="vis-panel-toggles">
                    <?php foreach ($chamadosSubtabs as $item): ?>
                    <label class="vis-toggle-row" data-key="<?= e($item['key']) ?>">
                        <span class="material-symbols-outlined vis-toggle-icon"><?= e($item['icon']) ?></span>
                        <span class="vis-toggle-label"><?= e($item['label']) ?></span>
                        <input type="checkbox" class="vis-toggle-input" data-key="<?= e($item['key']) ?>" <?= vis_is_on($vis, $item['key']) ? 'checked' : '' ?>>
                        <span class="vis-toggle-track"></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="vis-panel-group">
                <h4 class="vis-panel-group-title">
                    <span class="material-symbols-outlined">tune</span>
                    Accordions de Configurações do Sistema
                </h4>
                <p class="vis-panel-group-desc">Sub-accordions dentro da seção de Configurações do Sistema.</p>
                <div class="vis-panel-toggles">
                    <?php foreach ($confSubs as $item): ?>
                    <label class="vis-toggle-row" data-key="<?= e($item['key']) ?>">
                        <span class="material-symbols-outlined vis-toggle-icon"><?= e($item['icon']) ?></span>
                        <span class="vis-toggle-label"><?= e($item['label']) ?></span>
                        <input type="checkbox" class="vis-toggle-input" data-key="<?= e($item['key']) ?>" <?= vis_is_on($vis, $item['key']) ? 'checked' : '' ?>>
                        <span class="vis-toggle-track"></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</details>
