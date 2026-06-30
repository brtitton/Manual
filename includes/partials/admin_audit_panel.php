<div id="auditoria" class="content-section">
    <div class="audit-panel">
        <div class="audit-header">
            <div class="audit-title-wrap">
                <span class="material-symbols-outlined audit-title-icon">manage_search</span>
                <div>
                    <h2>Auditoria do Sistema</h2>
                    <p>Acompanhe acessos, alterações administrativas e eventos críticos do ambiente.</p>
                </div>
            </div>
            <div class="audit-header-actions">
                <button type="button" class="btn-secondary audit-export-btn" id="btnExportAuditTxt">
                    <span class="material-symbols-outlined">description</span>
                    TXT
                </button>
                <button type="button" class="btn-secondary audit-export-btn excel" id="btnExportAuditCsv">
                    <span class="material-symbols-outlined">table_view</span>
                    Excel
                </button>
                <button type="button" class="btn-add-type" id="btnRefreshAudit">
                    <span class="material-symbols-outlined">refresh</span>
                    Atualizar
                </button>
            </div>
        </div>

        <div class="audit-stats">
            <div class="audit-stat-card">
                <span class="material-symbols-outlined">fact_check</span>
                <small>Registros filtrados</small>
                <strong id="auditStatTotal">0</strong>
            </div>
            <div class="audit-stat-card">
                <span class="material-symbols-outlined">today</span>
                <small>Eventos hoje</small>
                <strong id="auditStatToday">0</strong>
            </div>
            <div class="audit-stat-card">
                <span class="material-symbols-outlined">groups</span>
                <small>Usuários ativos 30 dias</small>
                <strong id="auditStatUsers">0</strong>
            </div>
            <div class="audit-stat-card danger">
                <span class="material-symbols-outlined">warning</span>
                <small>Eventos críticos 30 dias</small>
                <strong id="auditStatCritical">0</strong>
            </div>
        </div>

        <div class="audit-filters">
            <div class="audit-filters-title">
                <span class="material-symbols-outlined">filter_alt</span>
                <div>
                    <strong>Filtros da auditoria</strong>
                    <small>Refine por usuário, ação, período, entidade, IP ou criticidade.</small>
                </div>
            </div>
            <div class="audit-field search">
                <label for="auditSearch">Busca</label>
                <input id="auditSearch" type="search" placeholder="Usuário, ação, descrição ou ID" autocomplete="off">
            </div>
            <div class="audit-field">
                <label for="auditAction">Ação</label>
                <select id="auditAction">
                    <option value="">Todas as ações</option>
                </select>
            </div>
            <div class="audit-field">
                <label for="auditEntity">Entidade</label>
                <select id="auditEntity">
                    <option value="">Todas</option>
                    <option value="auth">Acesso</option>
                    <option value="ticket">Chamado</option>
                    <option value="user">Usuário</option>
                    <option value="scheduled_task">Tarefa agendada</option>
                    <option value="system">Sistema</option>
                </select>
            </div>
            <div class="audit-field">
                <label for="auditUser">Usuário</label>
                <select id="auditUser">
                    <option value="">Todos os usuários</option>
                </select>
            </div>
            <div class="audit-field compact">
                <label for="auditCritical">Criticidade</label>
                <select id="auditCritical">
                    <option value="">Todos</option>
                    <option value="1">Somente críticos</option>
                </select>
            </div>
            <div class="audit-field compact ip">
                <label for="auditIp">IP</label>
                <input id="auditIp" type="search" placeholder="Ex.: 192.168" autocomplete="off">
            </div>
            <div class="audit-field compact date-from">
                <label for="auditDateFrom">De</label>
                <input id="auditDateFrom" type="date">
            </div>
            <div class="audit-field compact date-to">
                <label for="auditDateTo">Até</label>
                <input id="auditDateTo" type="date">
            </div>
            <button type="button" class="btn-secondary audit-clear" id="btnClearAudit">
                <span class="material-symbols-outlined">filter_alt_off</span>
                Limpar
            </button>
        </div>

        <div class="audit-table-card">
            <div class="audit-table-head">
                <div>
                    <h3>Eventos registrados</h3>
                    <p>Histórico técnico de acessos e alterações relevantes no sistema.</p>
                </div>
                <span id="auditPaginationInfo">Exibindo 0 registros</span>
            </div>
            <div class="table-responsive">
                <table class="notifications-table audit-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Usuário</th>
                            <th>Ação</th>
                            <th>Entidade</th>
                            <th>Descrição</th>
                            <th>Origem</th>
                        </tr>
                    </thead>
                    <tbody id="auditTableBody">
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <span class="material-symbols-outlined">manage_search</span>
                                    <p>Carregando auditoria...</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="audit-table-footer">
                <button type="button" class="btn-secondary" id="btnLoadMoreAudit">
                    <span class="material-symbols-outlined">expand_more</span>
                    Carregar mais
                </button>
            </div>
        </div>
    </div>
</div>
