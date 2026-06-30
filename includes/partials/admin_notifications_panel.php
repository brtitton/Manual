<!-- ABA AVISOS -->
<div id="avisos" class="content-section">
    <div class="ticket-types-header">
        <h2>Notificações e Avisos</h2>
        <button class="btn-add-type" id="btnNovoAviso" type="button">
            <span class="material-symbols-outlined">add_alert</span>
            Novo aviso
        </button>
    </div>

    <div class="summary-grid">
        <div class="summary-card">
            <div class="summary-icon blue">
                <span class="material-symbols-outlined">notifications</span>
            </div>
            <div class="summary-info">
                <span class="summary-label">Total enviados</span>
                <strong id="avisosTotal">0</strong>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-icon orange">
                <span class="material-symbols-outlined">mark_email_unread</span>
            </div>
            <div class="summary-info">
                <span class="summary-label">Não lidos</span>
                <strong id="avisosNaoLidos">0</strong>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-icon green">
                <span class="material-symbols-outlined">drafts</span>
            </div>
            <div class="summary-info">
                <span class="summary-label">Lidos</span>
                <strong id="avisosLidos">0</strong>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-icon red">
                <span class="material-symbols-outlined">campaign</span>
            </div>
            <div class="summary-info">
                <span class="summary-label">Avisos globais</span>
                <strong id="avisosGlobais">0</strong>
            </div>
        </div>
    </div>

    <div class="table-card">
        <div class="table-responsive">
            <table class="notifications-table" id="avisosTable">
                <thead>
                    <tr>
                        <th>Tipo</th>
                        <th>Título</th>
                        <th>Mensagem</th>
                        <th>Destino</th>
                        <th>Data</th>
                        <th>Status</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody id="avisosTableBody">
                    <tr>
                        <td colspan="7">
                            <div class="empty-state">
                                <span class="material-symbols-outlined">notifications_off</span>
                                <p>Nenhum aviso cadastrado.</p>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
