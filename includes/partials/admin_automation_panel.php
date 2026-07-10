<?php
$automationBase = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http')
    . '://' . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost')
    . rtrim(dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : ''), '/\\');
$automationBridgeUrl = $automationBase . '/includes/api/automation/linux_bridge.php';
$automationWebhookReceiverUrl = $automationBase . '/includes/api/automation/webhook_receiver.php';
$automationN8nEmailTicketUrl = $automationBase . '/includes/api/n8n/n8n_email_tickets.php';
$automationN8nDispatchUrl = $automationBase . '/includes/api/n8n/disparar_webhook.php';
$automationN8nPasswordTasksUrl = $automationBase . '/includes/api/n8n/n8n_password_tasks.php';

$n8wCfg = [
    'n8n_base_url' => '',
    'n8n_webhook_user_create' => '',
    'n8n_webhook_group_access' => '',
    'n8n_webhook_email' => '',
    'n8n_webhook_vpn' => '',
];
try {
    if (isset($_perfConn) && $_perfConn instanceof PDO) {
        if (!class_exists('AppSettings')) {
            require_once __DIR__ . '/../classes/AppSettings.php';
        }
        $n8wCfg = AppSettings::getMany($_perfConn, array_keys($n8wCfg), $n8wCfg);
    }
} catch (Throwable $e) {
    error_log('[AUTOMATION_PANEL] Falha ao carregar webhooks n8n: ' . $e->getMessage());
}
?>
<div id="automacao" class="content-section">
    <div class="automation-panel automation-workbench">
        <section class="automation-hero">
            <div class="automation-hero-copy">
                <span class="automation-eyebrow">Central operacional</span>
                <h2>Automação GLPI</h2>
                <p>Crie fluxos por tipo e motivo de chamado, escolha n8n ou agente Python Linux, acompanhe fila, webhooks, AD, e-mail e retorno para o GLPI em um único lugar.</p>
                <div class="automation-hero-actions">
                    <button type="button" class="btn-add-type" data-automation-tab-jump="builder">
                        <span class="material-symbols-outlined">add_task</span>
                        Criar automação
                    </button>
                    <button type="button" class="btn-secondary" id="btnAutomationHealth">
                        <span class="material-symbols-outlined">monitor_heart</span>
                        Verificar saúde
                    </button>
                </div>
            </div>
            <div class="automation-hero-grid">
                <div class="automation-hero-metric">
                    <span class="material-symbols-outlined">route</span>
                    <strong>2 modos</strong>
                    <small>n8n Webhook e Agente Python</small>
                </div>
                <div class="automation-hero-metric">
                    <span class="material-symbols-outlined">dns</span>
                    <strong>AD + E-mail</strong>
                    <small>COHAB, CAMG, SMTP e chamados</small>
                </div>
                <div class="automation-hero-metric">
                    <span class="material-symbols-outlined">fact_check</span>
                    <strong>Fila auditável</strong>
                    <small id="automationHealthText">Ainda não verificada</small>
                </div>
            </div>
        </section>

        <nav class="automation-tabs" aria-label="Navegação da automação" role="tablist">
            <button type="button" class="automation-tab is-active" data-automation-tab="overview" role="tab" aria-selected="true" aria-controls="automation-panel-overview" id="automation-tab-overview">
                <span class="material-symbols-outlined">dashboard_customize</span>
                Visão geral
            </button>
            <button type="button" class="automation-tab" data-automation-tab="builder" role="tab" aria-selected="false" aria-controls="automation-panel-builder" id="automation-tab-builder">
                <span class="material-symbols-outlined">rule_settings</span>
                Regras
            </button>
            <button type="button" class="automation-tab" data-automation-tab="connectors" role="tab" aria-selected="false" aria-controls="automation-panel-connectors" id="automation-tab-connectors">
                <span class="material-symbols-outlined">settings_ethernet</span>
                Agentes
            </button>
            <button type="button" class="automation-tab" data-automation-tab="integrations" role="tab" aria-selected="false" aria-controls="automation-panel-integrations" id="automation-tab-integrations">
                <span class="material-symbols-outlined">webhook</span>
                Webhooks
            </button>
            <button type="button" class="automation-tab" data-automation-tab="ops" role="tab" aria-selected="false" aria-controls="automation-panel-ops" id="automation-tab-ops">
                <span class="material-symbols-outlined">terminal</span>
                Fila
            </button>
            <button type="button" class="automation-tab" data-automation-tab="envio-lote" role="tab" aria-selected="false" aria-controls="automation-panel-envio-lote" id="automation-tab-envio-lote">
                <span class="material-symbols-outlined">contact_mail</span>
                Envio em Lote
            </button>
            <button type="button" class="automation-tab" data-automation-tab="modulos" role="tab" aria-selected="false" aria-controls="automation-panel-modulos" id="automation-tab-modulos">
                <span class="material-symbols-outlined">folder_zip</span>
                Módulos
            </button>
        </nav>

        <div class="automation-tab-hint" id="automationTabHint" aria-live="polite">
            <span class="material-symbols-outlined" id="automationTabHintIcon">dashboard_customize</span>
            <div>
                <strong id="automationTabHintTitle">Visão geral</strong>
                <small id="automationTabHintText">Acompanhe as regras cadastradas, modelos rápidos e o mapa operacional da automação.</small>
            </div>
        </div>

        <section class="automation-tab-panel is-active" data-automation-panel="overview" id="automation-panel-overview" role="tabpanel" aria-labelledby="automation-tab-overview">

            <div class="ops-kpi-bar" id="automationOpsKpi">
                <div class="ops-kpi-card" id="opsKpiPending">
                    <span class="material-symbols-outlined">schedule</span>
                    <strong id="opsKpiPendingVal">—</strong>
                    <small>Pendentes</small>
                </div>
                <div class="ops-kpi-card ops-kpi-running" id="opsKpiRunning">
                    <span class="material-symbols-outlined">sync</span>
                    <strong id="opsKpiRunningVal">—</strong>
                    <small>Em execução</small>
                </div>
                <div class="ops-kpi-card ops-kpi-error" id="opsKpiFailed">
                    <span class="material-symbols-outlined">error_outline</span>
                    <strong id="opsKpiFailedVal">—</strong>
                    <small>Com erro</small>
                </div>
                <div class="ops-kpi-card" id="opsKpiAgents">
                    <span class="material-symbols-outlined">support_agent</span>
                    <strong id="opsKpiAgentsVal">—</strong>
                    <small>Agentes online</small>
                </div>
                <div class="ops-health-chip ops-health-unknown" id="opsHealthChip">
                    <span class="material-symbols-outlined" id="opsHealthIcon">radio_button_unchecked</span>
                    <span id="opsHealthLabel">Aguardando...</span>
                    <span class="ops-health-pulse" id="opsHealthPulse" hidden></span>
                </div>
            </div>

            <div class="automation-overview-grid">
                <article class="automation-card automation-card-feature">
                    <div class="automation-card-head">
                        <span class="material-symbols-outlined">account_tree</span>
                        <div>
                            <h3>Mapa operacional</h3>
                            <p>O chamado entra no GLPI, a regra decide o executor e o retorno fica registrado no chamado.</p>
                        </div>
                    </div>
                    <div class="automation-routing-grid">
                        <div class="automation-route-chip">
                            <strong>1. Gatilho GLPI</strong>
                            <span>Tipo + motivo + campos do chamado</span>
                        </div>
                        <div class="automation-route-chip">
                            <strong>2. Executor</strong>
                            <span>Agente Python, n8n ou híbrido</span>
                        </div>
                        <div class="automation-route-chip">
                            <strong>3. Infra</strong>
                            <span>AD, e-mail, VPN, grupos, usuário</span>
                        </div>
                        <div class="automation-route-chip">
                            <strong>4. Retorno</strong>
                            <span>Acompanhamento, status e auditoria</span>
                        </div>
                    </div>
                </article>

                <article class="automation-card">
                    <div class="automation-card-head">
                        <span class="material-symbols-outlined">bolt</span>
                        <div>
                            <h3>Modelos rápidos</h3>
                            <p>Use como ponto de partida e ajuste antes de salvar.</p>
                        </div>
                    </div>
                    <div class="automation-template-grid">
                        <button type="button" class="automation-template" data-automation-template="password">
                            <span class="material-symbols-outlined">lock_reset</span>
                            <strong>Senha AD</strong>
                            <small>Rede, e-mail/VPN e link seguro.</small>
                        </button>
                        <button type="button" class="automation-template" data-automation-template="access">
                            <span class="material-symbols-outlined">admin_panel_settings</span>
                            <strong>Acessos</strong>
                            <small>Grupo, VPN e e-mail corporativo.</small>
                        </button>
                        <button type="button" class="automation-template" data-automation-template="absence">
                            <span class="material-symbols-outlined">event_busy</span>
                            <strong>Férias/atestado</strong>
                            <small>Bloqueio e senha provisória.</small>
                        </button>
                        <button type="button" class="automation-template" data-automation-template="mailticket">
                            <span class="material-symbols-outlined">mark_email_unread</span>
                            <strong>E-mail → chamado</strong>
                            <small>n8n IMAP com anexos.</small>
                        </button>
                    </div>
                </article>
            </div>

            <details class="automation-card automation-rules-card automation-accordion">
                <summary class="automation-card-head">
                    <span class="material-symbols-outlined">inventory</span>
                    <div>
                        <h3>Automações cadastradas</h3>
                        <p>Pause uma regra para editar com segurança. Reative quando terminar.</p>
                    </div>
                </summary>
                <div class="automation-accordion-body">
                    <div class="automation-rules-list" id="automationRulesList">
                        <div class="automation-empty">Nenhuma automação cadastrada.</div>
                    </div>
                </div>
            </details>
        </section>

        <section class="automation-tab-panel" data-automation-panel="builder" id="automation-panel-builder" role="tabpanel" aria-labelledby="automation-tab-builder" hidden>
            <details class="automation-card automation-builder-card automation-accordion">
                <summary class="automation-card-head">
                    <span class="material-symbols-outlined">rule_settings</span>
                    <div>
                        <h3>Construtor de automação</h3>
                        <p>Escolha o gatilho do chamado, o executor, a ação e o retorno para o solicitante.</p>
                    </div>
                </summary>
                <div class="automation-accordion-body">

                <form id="automationRuleForm" class="automation-form">
                    <input type="hidden" id="automationRuleId" value="">
                    <div class="automation-form-grid">
                        <label>
                            <span>Nome da automação</span>
                            <input type="text" id="automationRuleName" value="Reset de senha AD" maxlength="120">
                        </label>
                        <label>
                            <span>Tipo de automação</span>
                            <select id="automationRuleCode">
                                <option value="RESET_SENHA">Reset de senha</option>
                            </select>
                        </label>
                    </div>

                    <div class="automation-form-grid">
                        <label>
                            <span>Executor da automação</span>
                            <select id="automationExecutorType">
                                <option value="python_agent">Agente Python Linux</option>
                                <option value="n8n_webhook">n8n Webhook</option>
                                <option value="hybrid">Híbrido: GLPI fila + n8n/Python</option>
                            </select>
                            <small class="automation-help">Python é ideal para rede fechada/AD. n8n é ideal para integrações HTTP, IMAP e orquestração.</small>
                        </label>
                        <label>
                            <span>Conexão preferencial</span>
                            <select id="automationExecutorAgent">
                                <option value="">Qualquer conexão compatível</option>
                            </select>
                        </label>
                    </div>

                    <div class="automation-form-grid" id="automationN8nActionRow">
                        <label>
                            <span>Ação n8n</span>
                            <select id="automationN8nWebhookType">
                                <option value="">Não usar webhook n8n específico</option>
                                <option value="user_create">Criar usuário</option>
                                <option value="group_access">Liberar grupo/acesso</option>
                                <option value="email_create">Criar e-mail corporativo</option>
                                <option value="vpn">Liberar VPN</option>
                                <option value="custom">Webhook customizado</option>
                            </select>
                        </label>
                        <label>
                            <span>Webhook customizado</span>
                            <input type="url" id="automationWebhookUrl" maxlength="255" placeholder="Opcional. Ex.: https://n8n.../webhook/minha-acao">
                        </label>
                    </div>

                    <div id="automationTicketBindingSection">
                        <div class="automation-form-grid">
                            <label>
                                <span>Tipo de chamado</span>
                                <select id="automationRuleTicketType">
                                    <option value="">Carregando tipos...</option>
                                </select>
                                <input type="hidden" id="automationRuleCategory" value="Alteracao de Senha">
                            </label>
                            <label>
                                <span>Motivo do chamado</span>
                                <select id="automationRuleTicketMotive">
                                    <option value="">Selecione o tipo primeiro</option>
                                </select>
                            </label>
                        </div>

                        <label>
                            <span>Vínculo que será usado</span>
                            <input type="text" id="automationRuleBindingPreview" value="Selecione tipo e motivo" readonly>
                        </label>
                    </div>

                    <div class="automation-form-grid">
                        <label>
                            <span>Execução</span>
                            <select id="automationRuleAutoExecute">
                                <option value="1">Automática quando entrar na regra</option>
                                <option value="0">Criar job somente com aprovação</option>
                            </select>
                        </label>
                        <label>
                            <span>Aprovação</span>
                            <select id="automationRuleApprovalRequired">
                                <option value="0">Não exige aprovação</option>
                                <option value="1">Exige aprovação manual</option>
                            </select>
                        </label>
                    </div>

                    <div class="automation-form-grid">
                        <label>
                            <span>Destino AD</span>
                            <select id="automationAdTarget">
                                <option value="auto">Automático por motivo</option>
                                <option value="cohab">COHAB</option>
                                <option value="camg">CAMG</option>
                            </select>
                            <small class="automation-help">Férias/atestado/afastamento usam Automático para aplicar COHAB + CAMG corretamente.</small>
                        </label>
                        <label>
                            <span>Tentativas do executor</span>
                            <input type="number" id="automationRuleMaxAttempts" min="1" max="10" value="3">
                        </label>
                    </div>

                    <div id="automationIdentitySourceSection" class="automation-form-grid">
                        <label>
                            <span>Origem do e-mail</span>
                            <select id="automationEmailSource">
                                <option value="requester_email">E-mail do solicitante</option>
                                <option value="ticket_field">Campo do chamado</option>
                            </select>
                        </label>
                        <label>
                            <span>Origem do login</span>
                            <select id="automationLoginSource">
                                <option value="requester_login">Login do solicitante</option>
                                <option value="ticket_field">Campo do chamado</option>
                            </select>
                        </label>
                    </div>

                    <div id="automationCustomFields" class="automation-card automation-rules-card" hidden>
                        <div class="automation-card-head">
                            <span class="material-symbols-outlined">tune</span>
                            <div>
                                <h3>Campos personalizados</h3>
                                <p id="automationCustomFieldsIntro">Campos específicos desta automação.</p>
                            </div>
                        </div>
                        <div id="automationCustomFieldsBody" class="automation-form"></div>
                    </div>

                    <div id="automationTicketOutcomeSection">
                        <div class="automation-form-grid">
                            <label>
                                <span>Mudar status ao criar</span>
                                <select id="automationTicketStatusOnCreate">
                                    <option value="">Não alterar status</option>
                                </select>
                            </label>
                            <label>
                                <span>Mudar status no sucesso</span>
                                <select id="automationTicketStatusOnSuccess">
                                    <option value="">Não alterar status</option>
                                </select>
                            </label>
                        </div>

                        <label>
                            <span>Resposta automática no chamado</span>
                            <textarea id="automationResponseTemplate" rows="4" placeholder="Ex.: Solicitação processada pela automação. {{resultado}}"></textarea>
                            <small class="automation-help">Use marcadores como {{usuario}}, {{ticket}}, {{resultado}} e {{senha_provisoria}} quando a regra permitir.</small>
                        </label>

                        <div class="automation-form-grid">
                            <label>
                                <span>Responder solicitante</span>
                                <select id="automationRuleReplyRequester">
                                    <option value="1">Responder chamado</option>
                                    <option value="0">Não responder automaticamente</option>
                                </select>
                            </label>
                            <label>
                                <span>Encerramento</span>
                                <select id="automationRuleCloseTicket">
                                    <option value="0">Não fechar automaticamente</option>
                                    <option value="1">Fechar após sucesso</option>
                                </select>
                            </label>
                        </div>
                    </div>

                    <div class="automation-form-grid">
                        <label>
                            <span>Status da regra</span>
                            <select id="automationRuleEnabled">
                                <option value="1">Ativa</option>
                                <option value="0">Inativa</option>
                            </select>
                        </label>
                        <label>
                            <span>Palavras-chave</span>
                            <input type="text" id="automationKeywords" value="rede, meu rh, email, vpn, correio" maxlength="240">
                        </label>
                    </div>

                    <label>
                        <span>Descrição interna</span>
                        <textarea id="automationRuleDescription" rows="3">Quando um chamado entrar nessa categoria, criar um job pendente para o executor escolhido processar com auditoria.</textarea>
                    </label>

                    <div class="automation-actions">
                        <button type="button" class="btn-secondary" id="btnAutomationRuleCancel" hidden>
                            <span class="material-symbols-outlined">close</span>
                            Cancelar edição
                        </button>
                        <button type="submit" class="btn-add-type">
                            <span class="material-symbols-outlined">add_task</span>
                            <span id="automationRuleSubmitLabel">Criar automação</span>
                        </button>
                    </div>
                </form>
                </div>
            </details>
        </section>

        <section class="automation-tab-panel" data-automation-panel="connectors" id="automation-panel-connectors" role="tabpanel" aria-labelledby="automation-tab-connectors" hidden>
            <div class="automation-section-label">
                <span class="material-symbols-outlined">settings_ethernet</span>
                <div>
                    <strong>Agente Python e outros executores</strong>
                    <small>Cadastre quem executa automacoes: agente Python Linux, n8n ou outro executor controlado.</small>
                </div>
            </div>
            <div class="automation-connector-grid">
                <details class="automation-card automation-accordion" id="automationAgentsCard">
                    <summary class="automation-card-head">
                        <span class="material-symbols-outlined">settings_ethernet</span>
                        <div>
                            <h3>Agentes e conexões cadastradas</h3>
                            <p>Use este bloco para registrar o agente Python Linux, n8n ou qualquer executor customizado.</p>
                        </div>
                    </summary>
                    <div class="automation-accordion-body">
                    <div id="automationAgentsList" class="automation-rules-list">
                        <div class="automation-empty">Nenhuma conexão cadastrada.</div>
                    </div>

                    <form id="automationAgentForm" class="automation-form" style="margin-top: 1rem;">
                        <input type="hidden" id="automationAgentId" value="">
                        <div class="automation-form-grid">
                            <label>
                                <span>Nome da conexão</span>
                                <input type="text" id="automationAgentName" maxlength="120" placeholder="Ex.: Agente Python principal">
                            </label>
                            <label>
                                <span>Tipo</span>
                                <select id="automationAgentType">
                                    <option value="python">Python</option>
                                    <option value="n8n">n8n</option>
                                    <option value="custom">Custom / Outro</option>
                                </select>
                            </label>
                        </div>
                        <div class="automation-form-grid">
                            <label>
                                <span>URL base do executor</span>
                                <input type="url" id="automationAgentBaseUrl" placeholder="Ex.: http://10.181.89.49:8000 ou https://n8n...">
                            </label>
                            <label>
                                <span>Capacidades</span>
                                <input type="text" id="automationAgentCapabilities" maxlength="240" placeholder="ad, email, vpn, user_create, camg_unlock">
                            </label>
                        </div>
                        <div class="automation-form-grid">
                            <label>
                                <span>Status</span>
                                <select id="automationAgentActive">
                                    <option value="1">Ativa</option>
                                    <option value="0">Inativa</option>
                                </select>
                            </label>
                            <label>
                                <span>Chave gerada</span>
                                <input type="text" id="automationAgentKeyOutput" readonly placeholder="Aparece ao salvar">
                            </label>
                        </div>
                        <div class="automation-actions">
                            <button type="button" class="btn-secondary" id="btnAutomationAgentCancel" hidden>Cancelar edição</button>
                            <button type="submit" class="btn-add-type">
                                <span class="material-symbols-outlined">save</span>
                                <span id="automationAgentSubmitLabel">Salvar conexão</span>
                            </button>
                        </div>
                    </form>
                    </div>
                </details>

            </div>

            <div class="automation-section-label">
                <span class="material-symbols-outlined">account_tree</span>
                <div>
                    <strong>n8n - configuração do orquestrador</strong>
                    <small>Configuração geral para fluxos n8n, quando ele for usado como orquestrador externo.</small>
                </div>
            </div>
            <div class="automation-connector-grid">
                <details class="automation-card automation-accordion" id="automationN8nSettingsCard">
                    <summary class="automation-card-head">
                        <span class="material-symbols-outlined">hub</span>
                        <div>
                            <h3>Configuração n8n</h3>
                            <p>Configuração geral usada por fluxos n8n, senha, orquestração e webhooks.</p>
                        </div>
                    </summary>
                    <div class="automation-accordion-body">
                    <form class="automation-form system-settings-form" id="n8nSettingsForm">
                        <div class="automation-form-grid">
                            <label>
                                <span>Integração ativa</span>
                                <select id="n8nEnabled">
                                    <option value="1">Sim</option>
                                    <option value="0">Não</option>
                                </select>
                            </label>
                            <label>
                                <span>URL da API n8n</span>
                                <input type="url" id="n8nApiUrl" maxlength="255" placeholder="https://n8n.empresa.com.br/webhook/...">
                            </label>
                        </div>
                        <div class="automation-form-grid">
                            <label>
                                <span>Token da API</span>
                                <input type="password" id="n8nApiToken" maxlength="200" autocomplete="off" placeholder="Cole o token aqui">
                                <small class="automation-help">Deixe em branco para manter o token atual.</small>
                            </label>
                            <label>
                                <span>Validade do link de senha (min)</span>
                                <input type="number" id="n8nPasswordLinkTtl" min="5" max="1440" value="30">
                            </label>
                        </div>
                        <div class="system-settings-status" id="n8nSettingsStatus">
                            <span class="material-symbols-outlined">info</span>
                            <p>Clique em carregar para consultar os valores atuais.</p>
                        </div>
                        <div class="automation-actions">
                            <button type="button" class="btn-secondary" id="btnReloadN8n">
                                <span class="material-symbols-outlined">refresh</span>
                                Carregar n8n
                            </button>
                            <button type="submit" class="btn-add-type">
                                <span class="material-symbols-outlined">save</span>
                                Salvar n8n
                            </button>
                        </div>
                    </form>
                    </div>
                </details>
            </div>
        </section>

        <section class="automation-tab-panel" data-automation-panel="integrations" id="automation-panel-integrations" role="tabpanel" aria-labelledby="automation-tab-integrations" hidden>
            <section class="webhook-command-center">
                <div class="webhook-command-copy">
                    <span class="automation-eyebrow">Central de webhooks</span>
                    <h3>Webhooks separados por direção e ferramenta</h3>
                    <p>Recebimento, envio e ponte do agente ficam em blocos diferentes. Use os atalhos abaixo para abrir exatamente o tópico que precisa configurar.</p>
                </div>
                <div class="webhook-command-flow" aria-label="Fluxo de webhooks">
                    <div>
                        <span class="material-symbols-outlined">south_west</span>
                        <strong>Entrada GLPI</strong>
                        <small>Slug, token, handler e log por receptor</small>
                    </div>
                    <div>
                        <span class="material-symbols-outlined">rule</span>
                        <strong>Ferramenta</strong>
                        <small>COHAB/SGH, chamado, n8n ou Python</small>
                    </div>
                    <div>
                        <span class="material-symbols-outlined">hub</span>
                        <strong>Processo</strong>
                        <small>Gravar dados, abrir chamado ou criar job</small>
                    </div>
                    <div>
                        <span class="material-symbols-outlined">north_east</span>
                        <strong>Saída</strong>
                        <small>n8n, agente Linux, e-mail ou API externa</small>
                    </div>
                </div>
                <div class="webhook-command-actions">
                    <button type="button" class="webhook-command-card" data-open-webhook-section="accordionWebhookEndpoints">
                        <span class="material-symbols-outlined">lan</span>
                        <strong>Receber JSON</strong>
                        <small>Slugs, tokens e handlers de entrada.</small>
                    </button>
                    <button type="button" class="webhook-command-card" data-open-webhook-section="accordionWebhookLogs">
                        <span class="material-symbols-outlined">manage_search</span>
                        <strong>Logs recebidos</strong>
                        <small>Auditoria de payloads e erros.</small>
                    </button>
                    <button type="button" class="webhook-command-card" data-open-webhook-section="accordionSghBoleto">
                        <span class="material-symbols-outlined">receipt_long</span>
                        <strong>SGH/COHAB</strong>
                        <small>Boletos recebidos e exportação CSV.</small>
                    </button>
                    <button type="button" class="webhook-command-card" data-open-webhook-section="automationWebhookReceiverCard">
                        <span class="material-symbols-outlined">confirmation_number</span>
                        <strong>GLPI chamados</strong>
                        <small>Evento externo vira chamado.</small>
                    </button>
                    <button type="button" class="webhook-command-card" data-open-webhook-section="automationOutgoingWebhooksCard">
                        <span class="material-symbols-outlined">send</span>
                        <strong>Enviar n8n/API</strong>
                        <small>Saídas disparadas pelo GLPI.</small>
                    </button>
                    <button type="button" class="webhook-command-card" data-open-webhook-section="automationBridgeCard">
                        <span class="material-symbols-outlined">terminal</span>
                        <strong>Agente Python</strong>
                        <small>Ponte Linux em rede fechada.</small>
                    </button>
                </div>
            </section>

            <section class="webhook-mode-band">
                <article>
                    <span class="material-symbols-outlined">input</span>
                    <div>
                        <strong>Entradas estruturadas</strong>
                        <small>Use quando outro sistema precisa entregar dados ao GLPI. Ex.: COHAB boletos, WhatsApp, monitoramento, integrações externas.</small>
                    </div>
                </article>
                <article>
                    <span class="material-symbols-outlined">output</span>
                    <div>
                        <strong>Saídas automatizadas</strong>
                        <small>Use quando o GLPI deve chamar n8n, agente Python ou outra API a partir de um chamado, regra ou ação técnica.</small>
                    </div>
                </article>
            </section>

            <section class="webhook-tool-matrix" aria-label="Separação por ferramenta">
                <article>
                    <span class="material-symbols-outlined">lan</span>
                    <strong>GLPI Entrada</strong>
                    <small>Recebe JSON por slug e escolhe um handler. Use para APIs externas e webhooks que só precisam entregar dados.</small>
                </article>
                <article>
                    <span class="material-symbols-outlined">receipt_long</span>
                    <strong>COHAB/SGH</strong>
                    <small>Recebe boleto 2a via no contrato oficial, guarda dados e permite consultar/exportar sem virar fluxo n8n.</small>
                </article>
                <article>
                    <span class="material-symbols-outlined">account_tree</span>
                    <strong>n8n</strong>
                    <small>Fica reservado para orquestrar saídas: criar usuário, liberar grupo, e-mail, VPN e APIs externas.</small>
                </article>
                <article>
                    <span class="material-symbols-outlined">terminal</span>
                    <strong>Agente Python/Linux</strong>
                    <small>Fica reservado para execução em rede fechada, AD, LDAP, scripts e retorno técnico para o GLPI.</small>
                </article>
            </section>

            <div class="automation-section-label">
                <span class="material-symbols-outlined">terminal</span>
                <div>
                    <strong>Agente Python - ponte Linux</strong>
                    <small>URL usada pelo agente para consultar jobs, devolver resultado e trabalhar dentro da rede fechada.</small>
                </div>
            </div>

            <div class="automation-connector-grid">
                <details class="automation-card automation-accordion" id="automationBridgeCard">
                    <summary class="automation-card-head">
                        <span class="material-symbols-outlined">cable</span>
                        <div>
                            <h3>Ponte GLPI para agente Python</h3>
                            <p>Use esta ponte somente para o agente Linux dentro da rede fechada.</p>
                        </div>
                    </summary>
                    <div class="automation-accordion-body">
                    <div class="automation-endpoint-list">
                        <label>
                            <span>GLPI_BRIDGE_URL</span>
                            <input type="url" id="automationBridgeEndpoint" value="<?= htmlspecialchars($automationBridgeUrl, ENT_QUOTES, 'UTF-8') ?>" readonly>
                        </label>
                    </div>
                    </div>
                </details>
            </div>

            <div class="automation-section-label">
                <span class="material-symbols-outlined">confirmation_number</span>
                <div>
                    <strong>GLPI - receber eventos como chamados</strong>
                    <small>Configure o receptor que transforma eventos externos em chamados, atualizações ou fechamento.</small>
                </div>
            </div>
            <div class="automation-connector-grid">
                <details class="automation-card automation-webhook-receiver-card automation-accordion" id="automationWebhookReceiverCard">
                    <summary class="automation-card-head">
                        <span class="material-symbols-outlined">hub</span>
                        <div>
                            <h3>Webhook receptor GLPI</h3>
                            <p>Receba eventos externos, crie/atualize/feche chamados e registre histórico sem passar por plugin visual.</p>
                        </div>
                    </summary>
                    <div class="automation-accordion-body">

                    <form class="automation-form system-settings-form" id="automationWebhookReceiverForm">
                        <label class="automation-endpoint-copy">
                            <span>Endpoint público do receptor</span>
                            <input type="url" id="automationWebhookReceiverEndpoint" value="<?= htmlspecialchars($automationWebhookReceiverUrl, ENT_QUOTES, 'UTF-8') ?>" placeholder="<?= htmlspecialchars($automationWebhookReceiverUrl, ENT_QUOTES, 'UTF-8') ?>">
                            <small class="automation-help">Edite quando houver proxy, DNS público ou outro endereço de recebimento. Use POST JSON com header <strong>X-Glpi-Webhook-Token</strong>.</small>
                        </label>

                        <div class="automation-form-grid">
                            <label>
                                <span>Status do receptor</span>
                                <select id="automationWebhookEnabled">
                                    <option value="0">Desativado</option>
                                    <option value="1">Ativo</option>
                                </select>
                            </label>
                            <label>
                                <span>Prioridade padrão</span>
                                <select id="automationWebhookDefaultPriority">
                                    <option value="BAIXA">Baixa</option>
                                    <option value="MEDIA">Média</option>
                                    <option value="ALTA">Alta</option>
                                </select>
                            </label>
                        </div>

                        <div class="automation-form-grid automation-secret-grid">
                            <label>
                                <span>Token do webhook</span>
                                <div class="automation-secret-inline">
                                    <input type="password" id="automationWebhookToken" maxlength="200" autocomplete="off" placeholder="Deixe vazio para manter o token atual">
                                    <button type="button" class="btn-secondary automation-secret-toggle" id="btnAutomationWebhookTokenToggle" aria-label="Mostrar ou ocultar token" title="Mostrar ou ocultar token">
                                        <span class="material-symbols-outlined">visibility</span>
                                    </button>
                                </div>
                                <small id="automationWebhookTokenHint" class="automation-help">Nenhum token carregado.</small>
                            </label>
                            <label>
                                <span>Janela anti-duplicidade</span>
                                <input type="number" id="automationWebhookDuplicateHours" min="1" max="168" value="24">
                                <small class="automation-help">Eventos com mesmo título/host nesse período não criam chamado duplicado.</small>
                            </label>
                        </div>

                        <label>
                            <span>IPs permitidos</span>
                            <textarea id="automationWebhookAllowedIps" rows="3" placeholder="Opcional. Um por linha, CIDR ou vazio para aceitar qualquer origem. Ex.: 10.181.89.49"></textarea>
                            <small class="automation-help">Em produção, prefira informar o IP do n8n, Zabbix, agente Linux ou proxy confiável.</small>
                        </label>

                        <div class="automation-webhook-defaults">
                            <div class="automation-webhook-defaults-head">
                                <span class="material-symbols-outlined">tune</span>
                                <div>
                                    <strong>Padrões usados quando o payload não informar</strong>
                                    <small>Escolha solicitante, tipo, motivo e se a automação deve disparar ao criar o chamado.</small>
                                </div>
                            </div>
                            <div class="automation-webhook-defaults-grid">
                                <label>
                                    <span>Solicitante padrão</span>
                                    <select id="automationWebhookDefaultUser">
                                        <option value="">Carregando usuários...</option>
                                    </select>
                                </label>
                                <label>
                                    <span>Tipo padrão do chamado</span>
                                    <select id="automationWebhookDefaultTicketType">
                                        <option value="">Carregando tipos...</option>
                                    </select>
                                </label>
                                <label>
                                    <span>Motivo padrão</span>
                                    <select id="automationWebhookDefaultMotive">
                                        <option value="">Selecione um tipo primeiro</option>
                                    </select>
                                </label>
                                <label>
                                    <span>Ao criar chamado</span>
                                    <select id="automationWebhookAutoTrigger">
                                        <option value="1">Acionar regras de automação compatíveis</option>
                                        <option value="0">Só criar/atualizar chamado</option>
                                    </select>
                                </label>
                            </div>
                        </div>

                        <div class="automation-webhook-examples">
                            <div class="automation-webhook-example-head">
                                <span class="material-symbols-outlined">data_object</span>
                                <div>
                                    <strong>Payload mínimo</strong>
                                    <small>Modelo JSON editável para n8n, Zabbix, agente Linux ou outro sistema externo.</small>
                                </div>
                            </div>
                            <textarea id="automationWebhookPayloadExample" rows="8" spellcheck="false">{
  "action": "create",
  "title": "Alerta externo",
  "description": "Falha detectada",
  "severity": "high",
  "host": "srv-01"
}</textarea>
                        </div>

                        <div class="system-settings-status" id="automationWebhookReceiverStatus" hidden></div>

                        <div class="automation-actions">
                            <button type="button" class="btn-secondary" id="btnAutomationWebhookLoad">
                                <span class="material-symbols-outlined">refresh</span>
                                Carregar
                            </button>
                            <button type="button" class="btn-secondary" id="btnAutomationWebhookRotate">
                                <span class="material-symbols-outlined">vpn_key</span>
                                Gerar token
                            </button>
                            <button type="button" class="btn-secondary" id="btnAutomationWebhookTest">
                                <span class="material-symbols-outlined">fact_check</span>
                                Validar
                            </button>
                            <button type="submit" class="btn-add-type">
                                <span class="material-symbols-outlined">save</span>
                                Salvar receptor
                            </button>
                        </div>
                    </form>
                    </div>
                </details>
            </div>

            <div class="automation-section-label">
                <span class="material-symbols-outlined">send</span>
                <div>
                    <strong>Enviar webhooks - n8n/API</strong>
                    <small>Configure para onde o GLPI envia requisições quando uma regra precisa acionar sistemas externos.</small>
                </div>
            </div>
            <div class="automation-connector-grid">
                <details class="automation-card automation-accordion" id="automationOutgoingWebhooksCard">
                    <summary class="automation-card-head">
                        <span class="material-symbols-outlined">send</span>
                        <div>
                            <h3>Webhooks de saída n8n/API</h3>
                            <p>Configure para onde o GLPI envia eventos quando uma automação precisa acionar n8n, agente Python ou outra API.</p>
                        </div>
                    </summary>
                    <div class="automation-accordion-body">
                    <form class="automation-form system-settings-form" id="n8nWebhooksForm">
                        <input type="hidden" name="section" value="n8n">
                        <div class="automation-endpoint-list">
                            <label>
                                <span>Endpoint e-mail para chamado n8n</span>
                                <input type="url" value="<?= htmlspecialchars($automationN8nEmailTicketUrl, ENT_QUOTES, 'UTF-8') ?>" readonly>
                            </label>
                            <label>
                                <span>Disparador de webhooks n8n</span>
                                <input type="url" value="<?= htmlspecialchars($automationN8nDispatchUrl, ENT_QUOTES, 'UTF-8') ?>" readonly>
                            </label>
                            <label>
                                <span>Tarefas de senha n8n</span>
                                <input type="url" value="<?= htmlspecialchars($automationN8nPasswordTasksUrl, ENT_QUOTES, 'UTF-8') ?>" readonly>
                            </label>
                        </div>
                        <label>
                            <span>URL base do n8n</span>
                            <input type="text" id="n8wBaseUrl" name="n8n_base_url" maxlength="255" value="<?= htmlspecialchars($n8wCfg['n8n_base_url'], ENT_QUOTES, 'UTF-8') ?>" placeholder="http://localhost:5678">
                        </label>
                        <div class="automation-form-grid">
                            <label>
                                <span>Criar usuário</span>
                                <input type="text" id="n8wUserCreate" name="n8n_webhook_user_create" maxlength="255" value="<?= htmlspecialchars($n8wCfg['n8n_webhook_user_create'], ENT_QUOTES, 'UTF-8') ?>" placeholder="/webhook/criar-usuario">
                            </label>
                            <label>
                                <span>Liberar grupo/acesso</span>
                                <input type="text" id="n8wGroupAccess" name="n8n_webhook_group_access" maxlength="255" value="<?= htmlspecialchars($n8wCfg['n8n_webhook_group_access'], ENT_QUOTES, 'UTF-8') ?>" placeholder="/webhook/liberar-grupo">
                            </label>
                        </div>
                        <div class="automation-form-grid">
                            <label>
                                <span>Criar e-mail corporativo</span>
                                <input type="text" id="n8wEmail" name="n8n_webhook_email" maxlength="255" value="<?= htmlspecialchars($n8wCfg['n8n_webhook_email'], ENT_QUOTES, 'UTF-8') ?>" placeholder="/webhook/criar-email">
                            </label>
                            <label>
                                <span>Liberar VPN</span>
                                <input type="text" id="n8wVpn" name="n8n_webhook_vpn" maxlength="255" value="<?= htmlspecialchars($n8wCfg['n8n_webhook_vpn'], ENT_QUOTES, 'UTF-8') ?>" placeholder="/webhook/liberar-vpn">
                            </label>
                        </div>
                        <div class="system-settings-status" id="n8nWebhooksStatus" hidden></div>
                        <div class="automation-actions">
                            <button type="button" class="btn-secondary" id="btnTestN8nWebhooks">
                                <span class="material-symbols-outlined">wifi_tethering</span>
                                Testar conexão
                            </button>
                            <button type="submit" class="btn-add-type">
                                <span class="material-symbols-outlined">save</span>
                                Salvar webhooks
                            </button>
                        </div>
                    </form>
                    </div>
                </details>

            </div>
            <div class="automation-section-label">
                <span class="material-symbols-outlined">input</span>
                <div>
                    <strong>Receber webhooks - GLPI, SGH, WhatsApp, n8n e APIs</strong>
                    <small>Cadastre slugs e tokens de entrada, acompanhe logs e consulte painéis específicos como SGH/COHAB.</small>
                </div>
            </div>
            <?php require __DIR__ . '/admin_webhook_manager_panel.php'; ?>
        </section>

        <section class="automation-tab-panel" data-automation-panel="ops" id="automation-panel-ops" role="tabpanel" aria-labelledby="automation-tab-ops" hidden>
            <div class="automation-section-label">
                <span class="material-symbols-outlined">queue</span>
                <div>
                    <strong>Fila e execucao dos agentes</strong>
                    <small>Acompanhe agentes, jobs presos, testes e resultados antes de ativar em producao.</small>
                </div>
            </div>
            <details class="automation-card automation-accordion">
                <summary class="automation-card-head">
                    <span class="material-symbols-outlined">queue</span>
                    <div>
                        <h3>Fila dos agentes cadastrados</h3>
                        <p>Veja jobs livres, presos em cada agente e falhas antes de ligar a automação em produção.</p>
                    </div>
                </summary>
                <div class="automation-accordion-body">
                    <div id="automationAgentQueues" class="automation-agent-queues">
                        <div class="automation-empty">Fila dos agentes ainda não carregada.</div>
                    </div>
                </div>
            </details>

            <details class="automation-card automation-accordion">
                <summary class="automation-card-head">
                    <span class="material-symbols-outlined">science</span>
                    <div>
                        <h3>Teste de fila</h3>
                        <p>Crie um job de teste. O executor deve consultar a ponte, executar em dry-run e devolver o resultado.</p>
                    </div>
                </summary>
                <div class="automation-accordion-body">

                <form id="automationCreateTestForm" class="automation-form">
                    <div class="automation-form-grid">
                        <label>
                            <span>ID do chamado</span>
                            <input type="number" id="automationTestTicketId" min="1" placeholder="Ex.: 123">
                        </label>
                        <label>
                            <span>Login do usuário</span>
                            <input type="text" id="automationTestUserLogin" placeholder="Ex.: joao.silva" autocomplete="off">
                        </label>
                    </div>

                    <div class="automation-form-grid">
                        <label>
                            <span>E-mail do usuário</span>
                            <input type="email" id="automationTestUserEmail" placeholder="usuario@example.com" autocomplete="off">
                        </label>
                        <label>
                            <span>Destino AD do teste</span>
                            <select id="automationTestAdTarget">
                                <option value="auto">Automático</option>
                                <option value="cohab">COHAB</option>
                                <option value="camg">CAMG</option>
                            </select>
                        </label>
                    </div>

                    <div class="automation-actions">
                        <button type="submit" class="btn-add-type">
                            <span class="material-symbols-outlined">playlist_add</span>
                            Criar job de teste
                        </button>
                    </div>
                </form>

                <div class="automation-test-result" id="automationTestResult" hidden></div>
                </div>
            </details>

            <details class="automation-card automation-rules-card automation-accordion">
                <summary class="automation-card-head">
                    <span class="material-symbols-outlined">fact_check</span>
                    <div>
                        <h3>Fila da automação</h3>
                        <p>Acompanhe jobs pendentes, em execução, concluídos ou com erro.</p>
                    </div>
                </summary>
                <div class="automation-accordion-body">
                    <div class="automation-actions">
                        <button type="button" class="btn-secondary" id="btnAutomationJobsReload">
                            <span class="material-symbols-outlined">refresh</span>
                            Atualizar fila
                        </button>
                    </div>
                    <div class="automation-rules-list" id="automationJobsList">
                        <div class="automation-empty">Fila ainda não carregada.</div>
                    </div>
                </div>
            </details>
        </section>

        <?php require __DIR__ . '/admin_contratos_envio_panel.php'; ?>

        <!-- TAB: Download de Módulos -->
        <section class="automation-tab-panel" data-automation-panel="modulos" id="automation-panel-modulos" role="tabpanel" aria-labelledby="automation-tab-modulos" hidden>
            <?php require __DIR__ . '/admin_module_zip_panel.php'; ?>
        </section>
    </div>
</div>
