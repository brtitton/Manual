<!-- ACCORDION 1 — Gerenciar Usuários (mantém o acesso original à tela de usuários) -->
<details class="automation-card automation-accordion" id="accordionUsuariosGerenciar">
    <summary class="automation-card-head">
        <span class="material-symbols-outlined">manage_accounts</span>
        <div>
            <h3>Gerenciar Usuários</h3>
            <p>Cadastro, edição, perfis e acessos — tela completa de usuários.</p>
        </div>
    </summary>
    <div class="automation-accordion-body">
        <div class="usuarios-redirect-box">
            <span class="material-symbols-outlined usuarios-redirect-icon">groups</span>
            <h3 class="usuarios-redirect-title">Gerenciar Usuários</h3>
            <p class="usuarios-redirect-text">Clique no botão abaixo para acessar a página de usuários</p>
            <a href="users.php" class="btn-primary usuarios-redirect-link">
                <span class="material-symbols-outlined">arrow_forward</span>
                Ir para Usuários
            </a>
        </div>
    </div>
</details>

<!-- ACCORDION 2 — Templates de E-mail -->
<details class="automation-card automation-accordion" id="accordionUsuariosTemplates">
    <summary class="automation-card-head">
        <span class="material-symbols-outlined">mail_outline</span>
        <div>
            <h3>Templates de E-mail</h3>
            <p>Crie e gerencie modelos de e-mail com assunto, corpo HTML e arquivo anexado.</p>
        </div>
    </summary>
    <div class="automation-accordion-body">
        <div class="automation-actions" style="margin-bottom:1rem">
            <button type="button" class="btn-add-type" id="btnUeNovoTemplate">
                <span class="material-symbols-outlined">add</span>
                Novo template
            </button>
        </div>

        <div class="ce-table-wrap">
            <table class="notifications-table ce-table">
                <thead>
                    <tr>
                        <th>Nome do template</th>
                        <th>Assunto</th>
                        <th>Arquivo vinculado</th>
                        <th>Atualizado em</th>
                        <th style="width:100px; text-align:center">Ações</th>
                    </tr>
                </thead>
                <tbody id="ueTplTbody">
                    <tr><td colspan="5" class="ce-empty">Nenhum template cadastrado.</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</details>

<!-- ACCORDION 3 — Enviar E-mail em Lote -->
<details class="automation-card automation-accordion" id="accordionUsuariosEnvio">
    <summary class="automation-card-head">
        <span class="material-symbols-outlined">forward_to_inbox</span>
        <div>
            <h3>Enviar E-mail em Lote</h3>
            <p>Selecione usuários na grade e encaminhe um template de e-mail para os marcados.</p>
        </div>
    </summary>
    <div class="automation-accordion-body">

        <div class="ce-toolbar">
            <div class="ce-toolbar-left">
                <input type="text" id="ueBusca" class="ce-input-search" placeholder="Buscar nome, CPF, matrícula, e-mail…">
                <select id="ueFiltroNivel" class="ce-select">
                    <option value="">Todos os níveis</option>
                    <option value="admin">Admin</option>
                    <option value="dev">Dev</option>
                    <option value="tecnico">Técnico</option>
                    <option value="usuario">Usuário</option>
                </select>
                <select id="ueFiltroAtivo" class="ce-select">
                    <option value="">Ativo/Inativo (todos)</option>
                    <option value="sim">Somente ativos</option>
                    <option value="nao">Somente inativos</option>
                </select>
            </div>
            <div class="ce-toolbar-right">
                <button type="button" class="btn-secondary" id="btnUeEnviarSelecionados" disabled>
                    <span class="material-symbols-outlined">send</span>
                    Enviar e-mail (<span id="ueSelecionadosCount">0</span>)
                </button>
            </div>
        </div>

        <div class="ce-table-wrap">
            <table class="notifications-table ce-table" id="ueTable">
                <thead>
                    <tr>
                        <th style="width:36px"><input type="checkbox" id="ueCkAll" title="Selecionar todos"></th>
                        <th>Nome</th>
                        <th>CPF</th>
                        <th>Matrícula</th>
                        <th>E-mail</th>
                        <th>E-mail particular</th>
                        <th>Cargo</th>
                        <th>Setor/Gerência</th>
                        <th>Nível</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody id="ueTbody">
                    <tr><td colspan="10" class="ce-empty">Carregando…</td></tr>
                </tbody>
            </table>
        </div>

        <!-- Paginação (topo + rodapé) injetada por window.criarPagerTopo('ueTable') -->
    </div>
</details>

<!-- MODAL: Template de e-mail (criar/editar) -->
<div class="modal-backdrop" id="ueModalTplBackdrop"></div>
<div class="modal ce-modal-xwide" id="ueModalTpl" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">mail_outline</span>
                <h3 id="ueModalTplTitle">Novo template</h3>
            </div>
            <button class="modal-close" id="ueModalTplClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="ueTplId">
            <input type="hidden" id="ueTplArquivoAtual">
            <div class="form-row">
                <label for="ueTplNome">Nome do template</label>
                <input type="text" id="ueTplNome" placeholder="Ex.: Comunicado geral" maxlength="100">
            </div>
            <div class="form-row">
                <label for="ueTplAssunto">Assunto do e-mail</label>
                <input type="text" id="ueTplAssunto" placeholder="Ex.: Aviso importante — {nome}" maxlength="200">
            </div>

            <div class="ce-pdf-section">
                <div class="ce-pdf-section-title">
                    <span class="material-symbols-outlined">attach_file</span>
                    <strong>Arquivo anexado (opcional)</strong>
                </div>
                <div class="ce-pdf-upload-row">
                    <label class="btn-secondary ce-upload-btn" style="font-size:0.875rem;padding:0.45rem 1rem">
                        <span class="material-symbols-outlined" style="font-size:16px">upload</span>
                        Enviar arquivo
                        <input type="file" id="ueTplArquivoUpload" accept=".pdf,.docx,.doc,.xlsx,.xls,.txt,.jpg,.jpeg,.png" style="display:none">
                    </label>
                    <span id="ueTplUploadStatus" class="ce-upload-status"></span>
                </div>
                <div id="ueAnexoVinculadoPreview" class="ce-pdf-vinculado" style="display:none">
                    <span class="material-symbols-outlined" style="color:#2563eb;font-size:20px">description</span>
                    <span id="ueAnexoVinculadoNome"></span>
                    <button type="button" class="ce-pdf-remover" id="ueBtnRemoverAnexo" title="Remover vínculo">
                        <span class="material-symbols-outlined" style="font-size:16px">close</span>
                    </button>
                </div>
                <small style="color:var(--text-muted,#6b7280);font-size:0.78rem">
                    Arquivos ficam em <code>includes/docs/usuarios_anexos/</code>.
                </small>
            </div>

            <div class="form-row">
                <label for="ueTplCorpo">Corpo do e-mail (HTML)</label>
                <div class="ce-var-list">
                    <span class="ce-var-tag" data-var="{nome}">{nome}</span>
                    <span class="ce-var-tag" data-var="{cpf}">{cpf}</span>
                    <span class="ce-var-tag" data-var="{matricula}">{matricula}</span>
                    <span class="ce-var-tag" data-var="{email}">{email}</span>
                    <span class="ce-var-tag" data-var="{email_particular}">{email_particular}</span>
                    <span class="ce-var-tag" data-var="{telefone}">{telefone}</span>
                    <span class="ce-var-tag" data-var="{telefone_particular}">{telefone_particular}</span>
                    <span class="ce-var-tag" data-var="{cargo}">{cargo}</span>
                    <span class="ce-var-tag" data-var="{setor}">{setor}</span>
                </div>
                <textarea id="ueTplCorpo" rows="16" placeholder="<p>Prezado(a) {nome},</p>&#10;<p>Seu cargo cadastrado é {cargo}, no setor {setor}.</p>" style="font-family:monospace;font-size:0.82rem"></textarea>
            </div>
        </div>
        <div class="modal-footer" style="justify-content:flex-end;align-items:center;gap:.5rem;display:flex;padding:1rem 1.5rem;background:#fff">
            <button type="button" class="btn-secondary" id="ueModalTplCancelar" style="min-width:120px;justify-content:center">Cancelar</button>
            <button type="button" class="btn-add-type" id="ueBtnSalvarTemplate" style="min-width:160px;justify-content:center">
                <span class="material-symbols-outlined">save</span>
                Salvar template
            </button>
        </div>
    </div>
</div>

<!-- MODAL: Selecionar template para envio -->
<div class="modal-backdrop" id="ueModalEnvioBackdrop"></div>
<div class="modal" id="ueModalEnvio" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">send</span>
                <h3>Enviar e-mail em lote</h3>
            </div>
            <button class="modal-close" id="ueModalEnvioClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body">
            <p style="margin-bottom:1rem">Selecione o template para <strong><span id="ueEnvioCount">0</span> usuário(s)</strong>.</p>
            <div class="form-row">
                <label for="ueSelectTemplate">Template de e-mail</label>
                <select id="ueSelectTemplate" class="ce-select" style="width:100%">
                    <option value="">Carregando…</option>
                </select>
            </div>
            <div id="ueTemplatePreview" class="ce-tpl-preview" style="display:none">
                <strong>Assunto:</strong> <span id="uePrevAssunto"></span><br>
                <strong>Arquivo:</strong> <span id="uePrevArquivo"></span>
            </div>
            <details class="ce-lote-config" style="margin-top:.75rem;border:1px solid #e5e7eb;border-radius:8px;padding:.5rem .75rem">
                <summary style="cursor:pointer;font-size:.8rem;color:var(--text-muted,#6b7280);display:flex;align-items:center;gap:.35rem;list-style:none">
                    <span class="material-symbols-outlined" style="font-size:15px">tune</span>
                    Envio em lotes com pausa entre eles — <strong style="color:#111827">lote de <span id="ueLoteTamanhoLbl">30</span>, pausa de <span id="uePausaLbl">30</span>s</strong>
                </summary>
                <div style="display:flex;gap:1rem;margin-top:.6rem;flex-wrap:wrap">
                    <label style="font-size:.78rem;color:var(--text-muted,#6b7280)">Quantidade por lote
                        <input type="number" id="ueLoteTamanho" min="1" max="200" value="30" class="ce-input-search" style="width:90px;display:block;margin-top:.2rem">
                    </label>
                    <label style="font-size:.78rem;color:var(--text-muted,#6b7280)">Pausa entre lotes (s)
                        <input type="number" id="uePausa" min="0" max="600" value="30" class="ce-input-search" style="width:90px;display:block;margin-top:.2rem">
                    </label>
                    <button type="button" class="btn-secondary btn-sm" id="ueBtnSalvarLoteConfig" style="align-self:flex-end">
                        <span class="material-symbols-outlined" style="font-size:15px">save</span> Salvar padrão
                    </button>
                </div>
                <p style="font-size:.72rem;color:#9ca3af;margin:.5rem 0 0">Parâmetro compartilhado com o envio de Contratos.</p>
            </details>
            <div id="ueEnvioProgresso" style="display:none;margin-top:1rem">
                <div style="height:8px;background:#e5e7eb;border-radius:6px;overflow:hidden">
                    <div id="ueEnvioProgressoBar" style="height:100%;width:0;background:var(--custom-primary,#16a34a);transition:width .3s"></div>
                </div>
                <p id="ueEnvioProgressoTxt" style="font-size:.82rem;color:var(--text-muted,#6b7280);margin:.5rem 0 0;text-align:center"></p>
            </div>
        </div>
        <div class="modal-footer" style="justify-content:flex-end;align-items:center;gap:.5rem;display:flex;padding:1rem 1.5rem;background:#fff">
            <button type="button" class="btn-secondary" id="ueModalEnvioCancelar" style="min-width:120px;justify-content:center">Cancelar</button>
            <button type="button" class="btn-add-type" id="ueBtnConfirmarEnvio" style="min-width:160px;justify-content:center">
                <span class="material-symbols-outlined">send</span>
                Confirmar envio
            </button>
        </div>
    </div>
</div>
