<?php
if (!isset($_perfConn) || !($_perfConn instanceof PDO)) return;
if (!class_exists('WebhookManager')) require_once __DIR__ . '/../classes/WebhookManager.php';
?>

<div class="automation-section-label">
    <span class="material-symbols-outlined">input</span>
    <div>
        <strong>Receber webhooks</strong>
        <small>Cadastre entradas independentes para GLPI, WhatsApp, n8n, SGH e outras APIs.</small>
    </div>
</div>

<!-- â”€â”€â”€ Endpoints â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<details class="automation-card automation-accordion" id="accordionWebhookEndpoints">
    <summary class="automation-card-head">
        <span class="material-symbols-outlined">lan</span>
        <div>
            <h3>Receptores de entrada</h3>
            <p>Cada receptor tem slug, token, plataforma, handler e logs próprios.</p>
        </div>
    </summary>
    <div class="automation-accordion-body">
        <div class="webhook-manager-summary">
            <div>
                <strong>Entrada organizada por finalidade</strong>
                <span>Use um receptor para cada integração: SGH/COHAB, WhatsApp, n8n, API externa ou monitoramento.</span>
            </div>
            <code>Entrada GLPI: POST /includes/api/webhook/receive.php?slug=seu-slug</code>
        </div>
        <div class="sgh-spec-card">
            <div>
                <span class="material-symbols-outlined">receipt_long</span>
                <strong>Modelo oficial - Recuperacao de Boletos COHAB</strong>
                <small>Header: <code>x-api-key: TOKEN_DO_RECEPTOR</code>. Content-Type: <code>application/json</code>.</small>
            </div>
            <pre>{
  "rec_1": "12345",
  "rec_2": "67890",
  "numero_contrato": "0000.0000.0000-00",
  "nome_mutuario": "Joao da Silva",
  "cpf": "000.000.000-00",
  "telefone": "(31) 90000-0000",
  "data_contato": "22/06/2026",
  "hora_contato": "14:30",
  "numero_prestacao": "045",
  "cidade": "Belo Horizonte"
}</pre>
        </div>

        <div class="webhook-crud-toolbar">
            <label class="webhook-crud-field webhook-crud-search">
                <span>Buscar receptor</span>
                <div class="webhook-crud-input">
                    <span class="material-symbols-outlined">manage_search</span>
                    <input type="text" id="whEndpointSearch" placeholder="Nome, slug, handler ou plataforma">
                </div>
            </label>
            <label class="webhook-crud-field">
                <span>Plataforma</span>
                <div class="webhook-crud-input">
                    <span class="material-symbols-outlined">hub</span>
                    <select id="whEndpointPlatform">
                        <option value="">Todas</option>
                    </select>
                </div>
            </label>
            <label class="webhook-crud-field">
                <span>Status</span>
                <div class="webhook-crud-input">
                    <span class="material-symbols-outlined">toggle_on</span>
                    <select id="whEndpointStatus">
                        <option value="">Todos</option>
                        <option value="active">Ativos</option>
                        <option value="inactive">Inativos</option>
                    </select>
                </div>
            </label>
            <label class="webhook-crud-field">
                <span>Handler</span>
                <div class="webhook-crud-input">
                    <span class="material-symbols-outlined">conversion_path</span>
                    <select id="whEndpointHandler">
                        <option value="">Todos</option>
                    </select>
                </div>
            </label>
            <button class="btn-secondary btn-sm webhook-crud-refresh" id="btnReloadWebhooks" type="button">
                <span class="material-symbols-outlined">refresh</span> Recarregar
            </button>
        </div>

        <div class="webhook-crud-stats" id="whEndpointStats">
            <span><strong>0</strong> receptores</span>
            <span><strong>0</strong> ativos</span>
            <span><strong>0</strong> com erro</span>
        </div>

        <div class="automation-actions" style="justify-content:flex-end;margin-bottom:1rem;">
            <a class="btn-secondary" href="/webhook-tester/" target="_blank" rel="noopener">
                <span class="material-symbols-outlined">science</span> Testar fora do GLPI
            </a>
            <button class="btn-secondary" id="btnNewSghWebhook" type="button">
                <span class="material-symbols-outlined">receipt_long</span> Novo receptor COHAB
            </button>
            <button class="btn-add-type" id="btnNewWebhook" type="button">
                <span class="material-symbols-outlined">add</span> Novo receptor
            </button>
        </div>

        <div class="table-responsive">
            <table class="notifications-table assign-table" id="webhookEndpointsTable">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>URL (slug)</th>
                        <th>Handler</th>
                        <th>Plataforma</th>
                        <th>Token</th>
                        <th>Status</th>
                        <th>Recebidos</th>
                        <th>Operação</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody id="webhookEndpointsBody">
                    <tr><td colspan="9"><div class="empty-state">
                        <span class="material-symbols-outlined">webhook</span>
                        <p>Carregando...</p>
                    </div></td></tr>
                </tbody>
            </table>
        </div>

        <div class="webhook-url-tip">
            <span class="material-symbols-outlined" style="font-size:1rem;vertical-align:middle;">info</span>
            URL base: <code><?= htmlspecialchars((isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/')) ?>/includes/api/webhook/receive.php?slug=<em>slug</em></code>
        </div>
    </div>
</details>

<div class="automation-section-label">
    <span class="material-symbols-outlined">manage_search</span>
    <div>
        <strong>Logs de recebimento</strong>
        <small>Consulte o que chegou, o payload, status, erro e tempo de processamento.</small>
    </div>
</div>

<!-- â”€â”€â”€ Logs â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<details class="automation-card automation-accordion" id="accordionWebhookLogs">
    <summary class="automation-card-head">
        <span class="material-symbols-outlined">receipt_long</span>
        <div>
            <h3>Logs de entrada</h3>
            <p>Histórico de requisições recebidas, status, tempo de processamento e detalhe seguro do payload.</p>
        </div>
    </summary>
    <div class="automation-accordion-body">
        <div class="webhook-filter-panel">
            <label class="webhook-filter-field">
                <span>Endpoint</span>
                <div class="webhook-filter-input">
                    <span class="material-symbols-outlined">lan</span>
                    <select id="wlFilterEndpoint" class="form-control-sm">
                        <option value="">Todos os endpoints</option>
                    </select>
                </div>
            </label>
            <label class="webhook-filter-field">
                <span>Status</span>
                <div class="webhook-filter-input">
                    <span class="material-symbols-outlined">rule</span>
                    <select id="wlFilterStatus" class="form-control-sm">
                        <option value="">Todos os status</option>
                        <option value="processed">Processado</option>
                        <option value="duplicate">Duplicado</option>
                        <option value="error">Erro</option>
                        <option value="unauthorized">Não autorizado</option>
                    </select>
                </div>
            </label>
            <label class="webhook-filter-field">
                <span>Data inicial</span>
                <div class="webhook-filter-input">
                    <span class="material-symbols-outlined">event</span>
                    <input type="date" id="wlFilterFrom" class="form-control-sm">
                </div>
            </label>
            <label class="webhook-filter-field">
                <span>Data final</span>
                <div class="webhook-filter-input">
                    <span class="material-symbols-outlined">event_available</span>
                    <input type="date" id="wlFilterTo" class="form-control-sm">
                </div>
            </label>
            <button class="btn-secondary btn-sm webhook-filter-submit" id="btnLogPrune" type="button" title="Limpar logs com mais de 90 dias">
                <span class="material-symbols-outlined">delete_sweep</span> Limpar antigos
            </button>
        </div>

        <div class="webhook-log-nav">
            <span id="wlTotal">0 registros</span>
            <div>
                <button class="btn-icon" id="btnLogPrev" disabled><span class="material-symbols-outlined">chevron_left</span></button>
                <span id="wlPage">Pág. 1/1</span>
                <button class="btn-icon" id="btnLogNext" disabled><span class="material-symbols-outlined">chevron_right</span></button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="notifications-table assign-table" id="webhookLogsTable">
                <thead>
                    <tr>
                        <th>Data/Hora</th>
                        <th>Endpoint</th>
                        <th>IP</th>
                        <th>Status</th>
                        <th>Tempo</th>
                        <th>Código</th>
                        <th>Detalhe</th>
                        <th>Ação</th>
                    </tr>
                </thead>
                <tbody id="webhookLogsBody">
                    <tr><td colspan="8"><div class="empty-state">
                        <span class="material-symbols-outlined">receipt_long</span>
                        <p>Carregando...</p>
                    </div></td></tr>
                </tbody>
            </table>
        </div>
    </div>
</details>

<div class="automation-section-label">
    <span class="material-symbols-outlined">receipt_long</span>
    <div>
        <strong>SGH/COHAB - boletos recebidos</strong>
        <small>Visualize e exporte os boletos recebidos pelo receptor SGH.</small>
    </div>
</div>

<!-- â”€â”€â”€ Painel SGH Boleto â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<details class="automation-card automation-accordion" id="accordionSghBoleto">
    <summary class="automation-card-head">
        <span class="material-symbols-outlined">receipt</span>
        <div>
            <h3>COHAB - Boletos recebidos</h3>
            <p>Registros recebidos via webhook de recuperacao de boletos COHAB.</p>
        </div>
    </summary>
    <div class="automation-accordion-body">
        <div class="sgh-filter-panel">
            <label class="sgh-filter-field sgh-filter-field-search">
                <span>Nome, CPF, contrato, telefone, cidade ou prestacao</span>
                <div class="sgh-filter-input">
                    <span class="material-symbols-outlined">manage_search</span>
                    <input type="text" id="sghSearch" class="form-control-sm" placeholder="Digite para localizar o registro">
                </div>
            </label>
            <label class="sgh-filter-field">
                <span>Data inicial</span>
                <div class="sgh-filter-input">
                    <span class="material-symbols-outlined">event</span>
                    <input type="date" id="sghFrom" class="form-control-sm">
                </div>
            </label>
            <label class="sgh-filter-field">
                <span>Data final</span>
                <div class="sgh-filter-input">
                    <span class="material-symbols-outlined">event_available</span>
                    <input type="date" id="sghTo" class="form-control-sm">
                </div>
            </label>
            <div class="sgh-filter-actions">
                <button class="btn-add-type btn-sm sgh-filter-submit" id="btnSghSearch" type="button">
                    <span class="material-symbols-outlined">search</span> Buscar
                </button>
                <button class="btn-secondary btn-sm sgh-filter-submit" id="btnSghExportCsv" type="button">
                    <span class="material-symbols-outlined">download</span> CSV
                </button>
            </div>
        </div>
        <div class="webhook-log-nav">
            <span id="sghTotal">0 registros</span>
            <div>
                <button class="btn-icon" id="btnSghPrev" disabled><span class="material-symbols-outlined">chevron_left</span></button>
                <span id="sghPage">Pág. 1/1</span>
                <button class="btn-icon" id="btnSghNext" disabled><span class="material-symbols-outlined">chevron_right</span></button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="notifications-table assign-table" id="sghBoletoTable">
                <thead>
                    <tr>
                        <th>Data/Hora</th>
                        <th>Contrato</th>
                        <th>Nome</th>
                        <th>CPF</th>
                        <th>Telefone</th>
                        <th>Cidade</th>
                        <th>Prestação</th>
                        <th>Rec1</th>
                        <th>Rec2</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody id="sghBoletoBody">
                    <tr><td colspan="10"><div class="empty-state">
                        <span class="material-symbols-outlined">receipt</span>
                        <p>Carregando...</p>
                    </div></td></tr>
                </tbody>
            </table>
        </div>
    </div>
</details>

<!-- â”€â”€â”€ Modal Endpoint â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div id="webhookModal" class="kb-modal-pro-overlay" style="display:none;">
    <div class="kb-modal-pro" style="max-width:580px;width:95%;">
        <div class="kb-modal-pro-header">
            <span class="material-symbols-outlined">webhook</span>
            <h3 id="webhookModalTitle">Novo receptor webhook</h3>
            <button class="kb-modal-close" id="webhookModalClose" type="button">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>

        <div class="kb-modal-pro-body">
            <form id="webhookForm">
                <input type="hidden" id="webhookId">

                <div class="cfg-field-row">
                    <label style="flex:1">
                        Nome <span style="color:var(--danger)">*</span>
                        <input type="text" id="webhookName" maxlength="120" required placeholder="Ex: SGH - Boleto 2 via">
                    </label>
                </div>

                <div class="cfg-field-row">
                    <label style="flex:1">
                        Slug (URL) <span style="color:var(--danger)">*</span>
                        <input type="text" id="webhookSlug" maxlength="80" required placeholder="sgh-boleto">
                        <small style="color:var(--text-muted)">Editável. Use apenas letras minúsculas, números e hífens. Ao alterar, a URL pública do webhook muda.</small>
                    </label>
                </div>

                <div class="webhook-modal-url-preview">
                    <span class="material-symbols-outlined">link</span>
                    <code id="webhookUrlPreview">/includes/api/webhook/receive.php?slug=</code>
                </div>

                <div class="cfg-field-row">
                    <label style="flex:1">
                        Handler <span style="color:var(--danger)">*</span>
                        <select id="webhookHandler" required>
                            <?php foreach (WebhookManager::HANDLERS as $class => $label): ?>
                                <option value="<?= htmlspecialchars($class) ?>"><?= htmlspecialchars($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>

                <div class="cfg-field-row">
                    <label style="flex:1">
                        Plataforma de origem
                        <select id="webhookPlatform">
                            <option value="auto">Detectar pelo payload</option>
                            <option value="whatsapp">WhatsApp</option>
                            <option value="n8n">n8n</option>
                            <option value="api">API / sistema externo</option>
                            <option value="zabbix">Zabbix / monitoramento</option>
                            <option value="sgh">SGH</option>
                        </select>
                        <small style="color:var(--text-muted)">Para boletos COHAB, escolha SGH e o handler COHAB - Boletos 2a via.</small>
                    </label>
                </div>

                <div class="cfg-field-row">
                    <label style="flex:1">
                        Descrição
                        <input type="text" id="webhookDescription" maxlength="255" placeholder="Descrição opcional">
                    </label>
                </div>

                <div class="cfg-field-row">
                    <label style="flex:1">
                        IPs autorizados
                        <textarea id="webhookAllowedIps" rows="3" placeholder="Deixe vazio para aceitar qualquer IP.&#10;Um por linha. Aceita CIDR: 192.168.1.0/24&#10;Use * para qualquer IP (mesmo que vazio)."></textarea>
                    </label>
                </div>

                <div class="cfg-field-row" style="align-items:center;gap:0.75rem;">
                    <label class="perf-toggle" style="margin:0;">
                        <input type="checkbox" id="webhookActive" class="perf-toggle-input" checked>
                        <span class="perf-toggle-track"></span>
                        <span class="perf-toggle-label">Ativo</span>
                    </label>
                </div>

                <!-- Token - exibido apenas na cria�§Ã£o ou ap�³s rotate -->
                <div id="tokenSection" style="display:none;margin-top:1rem;" class="token-reveal-box">
                    <div class="token-reveal-header">
                        <span class="material-symbols-outlined" style="color:var(--color-warning,#f59e0b);">warning</span>
                        <strong>Copie o token agora - ele não será exibido novamente.</strong>
                    </div>
                    <div class="token-reveal-value">
                        <code id="tokenDisplay"></code>
                        <button type="button" id="btnCopyToken" class="btn-secondary btn-sm">
                            <span class="material-symbols-outlined">content_copy</span> Copiar
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div class="kb-modal-pro-footer">
            <button type="button" class="btn-secondary" id="webhookModalCancel">Cancelar</button>
            <button type="submit" form="webhookForm" class="btn-add-type" id="btnSaveWebhook">
                <span class="material-symbols-outlined">save</span> Salvar
            </button>
        </div>
    </div>
</div>

<style>
.webhook-url-tip {
    margin-top: 0.75rem;
    padding: 0.5rem 0.75rem;
    background: var(--bg-subtle, #f8f9fa);
    border-radius: var(--ui-radius-md);
    font-size: 0.8rem;
    color: var(--text-muted);
}
.webhook-url-tip code { font-size: 0.78rem; }
.webhook-manager-summary {
    display: flex;
    justify-content: space-between;
    gap: 1rem;
    align-items: center;
    margin-bottom: 1rem;
    padding: 0.875rem 1rem;
    border: 1px solid #dbeafe;
    border-radius: 10px;
    background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
}
.webhook-manager-summary strong {
    display: block;
    color: #0f172a;
    font-size: 0.95rem;
    margin-bottom: 0.2rem;
}
.webhook-manager-summary span {
    color: #52647a;
    font-size: 0.82rem;
}
.webhook-manager-summary code {
    max-width: 48%;
    padding: 0.45rem 0.6rem;
    border: 1px solid #d8e4ef;
    border-radius: 8px;
    background: #f8fafc;
    color: #155d91;
    font-size: 0.78rem;
    word-break: break-all;
}
.sgh-spec-card {
    display: grid;
    grid-template-columns: minmax(260px, .9fr) minmax(320px, 1.1fr);
    gap: 1rem;
    align-items: stretch;
    margin-bottom: 1rem;
    padding: 1rem;
    border: 1px solid #c7d2fe;
    border-radius: 10px;
    background: linear-gradient(135deg, #eef6ff 0%, #ffffff 100%);
}
.sgh-spec-card > div {
    display: flex;
    flex-direction: column;
    gap: .45rem;
    color: #0f172a;
}
.sgh-spec-card .material-symbols-outlined {
    width: 2.5rem;
    height: 2.5rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    background: #dbeafe;
    color: #1d4ed8;
}
.sgh-spec-card strong {
    font-size: .98rem;
}
.sgh-spec-card small {
    color: #52647a;
    line-height: 1.45;
}
.sgh-spec-card pre {
    margin: 0;
    max-height: 260px;
    overflow: auto;
    white-space: pre-wrap;
    word-break: break-word;
    border-radius: 8px;
    background: #0f172a;
    color: #e5edf8;
    padding: .875rem;
    font: 12px/1.55 Consolas, 'Courier New', monospace;
}
.webhook-crud-toolbar {
    display: grid;
    grid-template-columns: minmax(260px, 1.4fr) minmax(160px, .7fr) minmax(150px, .6fr) minmax(210px, .9fr) auto;
    gap: 0.875rem;
    align-items: end;
    margin-bottom: 0.85rem;
    padding: 0.875rem;
    border: 1px solid #dbeafe;
    border-radius: 10px;
    background: #ffffff;
}
.webhook-crud-field {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    min-width: 0;
}
.webhook-crud-field > span {
    color: #334155;
    font-size: 0.75rem;
    font-weight: 800;
}
.webhook-crud-input {
    position: relative;
    display: flex;
    align-items: center;
    min-width: 0;
}
.webhook-crud-input > .material-symbols-outlined {
    position: absolute;
    left: 0.75rem;
    color: var(--custom-primary, #2f86d3);
    font-size: 1.1rem;
    pointer-events: none;
}
.webhook-crud-input input,
.webhook-crud-input select {
    width: 100%;
    min-height: 2.6rem;
    padding: 0 0.8rem 0 2.3rem;
    border: 1px solid #d8e2ef;
    border-radius: 8px;
    background: #ffffff;
    color: #0f172a;
    font-size: 0.85rem;
    outline: none;
}
.webhook-crud-input input:focus,
.webhook-crud-input select:focus {
    border-color: var(--custom-primary, #2f86d3);
    box-shadow: 0 0 0 3px rgba(47, 134, 211, .12);
}
.webhook-crud-refresh {
    min-height: 2.6rem;
    white-space: nowrap;
}
.webhook-crud-stats {
    display: flex;
    flex-wrap: wrap;
    gap: 0.55rem;
    margin: 0 0 1rem;
}
.webhook-crud-stats span {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2rem;
    padding: 0 0.7rem;
    border: 1px solid #dbeafe;
    border-radius: 999px;
    background: #f8fbff;
    color: #475569;
    font-size: 0.78rem;
}
.webhook-crud-stats strong {
    color: #0f172a;
}
.webhook-modal-url-preview {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin: -0.2rem 0 0.85rem;
    padding: 0.55rem 0.65rem;
    border: 1px solid #d8e2ef;
    border-radius: 8px;
    background: #f8fafc;
    color: #155d91;
}
.webhook-modal-url-preview .material-symbols-outlined {
    font-size: 1.05rem;
}
.webhook-modal-url-preview code {
    font-size: 0.78rem;
    word-break: break-all;
}
#webhookModal.kb-modal-pro-overlay {
    position: fixed;
    inset: 0;
    z-index: 6000;
    align-items: center;
    justify-content: center;
    padding: 24px;
    background: rgba(15, 23, 42, .48);
    backdrop-filter: blur(3px);
    overflow: hidden;
}
#webhookModal .kb-modal-pro {
    background: #ffffff;
    border-radius: 12px;
    box-shadow: 0 24px 70px rgba(15, 23, 42, .28);
    overflow: hidden;
    max-height: min(760px, calc(100dvh - 48px));
    display: flex;
    flex-direction: column;
    margin: 0;
}
#webhookModal .kb-modal-pro-header {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 1rem 1.15rem;
    border-bottom: 1px solid #e5edf5;
    background: #f8fafc;
}
#webhookModal .kb-modal-pro-header h3 {
    flex: 1;
    margin: 0;
    color: #0f172a;
    font-size: 1.1rem;
}
#webhookModal .kb-modal-close {
    width: 2.25rem;
    height: 2.25rem;
    border: 1px solid #dbe4ef;
    border-radius: 8px;
    background: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}
#webhookModal .kb-modal-pro-body {
    padding: 1rem 1.15rem;
    overflow-y: auto;
}
#webhookForm .cfg-field-row {
    display: flex;
    gap: 0.85rem;
    align-items: flex-start;
    margin-bottom: 0.85rem;
}
#webhookForm label {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    color: #0f172a;
    font-size: 0.84rem;
    font-weight: 800;
    line-height: 1.3;
}
#webhookForm label small {
    font-size: 0.75rem;
    font-weight: 600;
    line-height: 1.35;
}
#webhookForm input[type="text"],
#webhookForm select,
#webhookForm textarea {
    width: 100%;
    min-height: 2.55rem;
    padding: 0 0.75rem;
    border: 1px solid #d8e2ef;
    border-radius: 8px;
    background: #ffffff;
    color: #0f172a;
    font-size: 0.9rem;
    outline: none;
}
#webhookForm textarea {
    min-height: 5.2rem;
    padding-top: 0.65rem;
    padding-bottom: 0.65rem;
    resize: vertical;
}
#webhookForm input[type="text"]:focus,
#webhookForm select:focus,
#webhookForm textarea:focus {
    border-color: var(--custom-primary, #2f86d3);
    box-shadow: 0 0 0 3px rgba(47, 134, 211, .12);
}
#webhookForm .perf-toggle {
    flex-direction: row;
    align-items: center;
    min-height: 2.2rem;
    font-weight: 700;
}
#webhookModal .kb-modal-pro-footer {
    display: flex;
    justify-content: flex-end;
    gap: 0.75rem;
    padding: 0.95rem 1.15rem;
    border-top: 1px solid #e5edf5;
    background: #f8fafc;
}
#webhookModal .kb-modal-pro-footer button {
    min-height: 2.55rem;
}
.webhook-log-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    align-items: center;
    margin-bottom: 0.75rem;
}
.webhook-filter-panel,
.sgh-filter-panel {
    display: grid;
    grid-template-columns: minmax(220px, 1fr) minmax(180px, .8fr) minmax(170px, .7fr) minmax(170px, .7fr) auto;
    gap: 0.875rem;
    align-items: end;
    margin-bottom: 1rem;
    padding: 0.875rem;
    border: 1px solid var(--custom-primary-border, #dbeafe);
    border-radius: var(--ui-radius-md, 10px);
    background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
}
.sgh-filter-panel {
    grid-template-columns: minmax(280px, 1.6fr) minmax(170px, .7fr) minmax(170px, .7fr) auto;
}
.webhook-filter-field,
.sgh-filter-field {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    min-width: 0;
}
.webhook-filter-field > span,
.sgh-filter-field > span {
    color: #334155;
    font-size: 0.75rem;
    font-weight: 800;
}
.webhook-filter-input,
.sgh-filter-input {
    position: relative;
    display: flex;
    align-items: center;
    min-width: 0;
}
.webhook-filter-input > .material-symbols-outlined,
.sgh-filter-input > .material-symbols-outlined {
    position: absolute;
    left: 0.75rem;
    color: var(--custom-primary, #2f86d3);
    font-size: 1.15rem;
    pointer-events: none;
}
.webhook-filter-input input,
.webhook-filter-input select,
.sgh-filter-input input {
    width: 100%;
    min-height: 2.75rem;
    padding: 0 0.875rem 0 2.35rem;
    border: 1px solid #d8e2ef;
    border-radius: 8px;
    background: #ffffff;
    color: #0f172a;
    font-size: 0.875rem;
    outline: none;
}
.webhook-filter-input select {
    appearance: none;
    cursor: pointer;
}
.webhook-filter-input input:focus,
.webhook-filter-input select:focus,
.sgh-filter-input input:focus {
    border-color: var(--custom-primary, #2f86d3);
    box-shadow: 0 0 0 3px var(--custom-primary-hover, rgba(47, 134, 211, .12));
}
.webhook-filter-submit,
.sgh-filter-submit {
    min-height: 2.75rem;
    padding: 0 1.125rem;
    white-space: nowrap;
}
.sgh-filter-actions {
    display: flex;
    gap: 0.5rem;
    align-items: center;
    flex-wrap: wrap;
}
@media (max-width: 980px) {
    .webhook-filter-panel,
    .sgh-filter-panel {
        grid-template-columns: 1fr 1fr;
    }
    .webhook-filter-submit,
    .sgh-filter-field-search,
    .sgh-filter-actions,
    .sgh-filter-submit {
        grid-column: 1 / -1;
    }
}
@media (max-width: 620px) {
    .webhook-filter-panel,
    .sgh-filter-panel {
        grid-template-columns: 1fr;
    }
    .webhook-filter-submit,
    .sgh-filter-field-search,
    .sgh-filter-actions,
    .sgh-filter-submit {
        grid-column: auto;
    }
    .sgh-filter-actions {
        flex-direction: column;
        align-items: stretch;
    }
}
.webhook-log-nav {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 0.82rem;
    color: var(--text-muted);
    margin-bottom: 0.5rem;
}
.webhook-url { font-size: 0.78rem; word-break: break-all; }
.token-hint  { font-size: 0.82rem; letter-spacing: 0.05em; opacity: 0.7; }
.token-reveal-box {
    background: #fffbeb;
    border: 1px solid #f59e0b;
    border-radius: var(--ui-radius-md);
    padding: 0.75rem 1rem;
}
.token-reveal-header {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 0.5rem;
    font-size: 0.85rem;
}
.token-reveal-value {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}
.token-reveal-value code {
    flex: 1;
    font-size: 0.8rem;
    word-break: break-all;
    background: #fff;
    padding: 0.25rem 0.5rem;
    border-radius: 4px;
    border: 1px solid #e5e7eb;
}
.badge-active   { background: #d1fae5; color: #065f46; border-radius: 999px; padding: 2px 8px; font-size: 0.75rem; }
.badge-inactive { background: #f3f4f6; color: #6b7280; border-radius: 999px; padding: 2px 8px; font-size: 0.75rem; }
.badge-status   { border-radius: 999px; padding: 2px 8px; font-size: 0.75rem; }
.badge-processed    { background: #d1fae5; color: #065f46; }
.badge-duplicate    { background: #e0e7ff; color: #3730a3; }
.badge-error        { background: #fee2e2; color: #991b1b; }
.badge-unauthorized { background: #fef3c7; color: #92400e; }
.badge-received     { background: #f3f4f6; color: #374151; }
.log-error-hint { color: var(--danger, #dc2626); font-size: 0.8rem; cursor: help; }
.btn-icon-danger { color: var(--danger, #dc2626) !important; }
.actions-cell { white-space: nowrap; }
.webhook-op-actions {
    display: inline-flex;
    gap: 0.35rem;
    align-items: center;
    white-space: nowrap;
}
.webhook-platform-pill {
    display: inline-flex;
    align-items: center;
    border-radius: 999px;
    padding: 2px 8px;
    background: #e0f2fe;
    color: #075985;
    font-size: 0.75rem;
    font-weight: 700;
}
@media (max-width: 760px) {
    .webhook-manager-summary {
        flex-direction: column;
        align-items: stretch;
    }
    .webhook-manager-summary code {
        max-width: none;
    }
    .sgh-spec-card {
        grid-template-columns: 1fr;
    }
    .webhook-crud-toolbar {
        grid-template-columns: 1fr;
    }
}
</style>

<script src="includes/js/admin_webhook_manager.js?v=<?= ver('includes/js/admin_webhook_manager.js') ?>"></script>

