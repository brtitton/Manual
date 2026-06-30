<details class="server-accordion task-page-accordion admin-standard-accordion">
    <summary>
        <span class="material-symbols-outlined">event_available</span>
        <div>
            <strong>Calendário operacional</strong>
            <small>Cadastre feriados, recessos e exceções de dia útil para relatórios, SLA e rotinas administrativas.</small>
        </div>
    </summary>

    <div class="task-page-header">
        <div class="task-header-info">
            <strong>Feriados e recessos</strong>
            <span>Use a lista como painel principal. Crie ou edite um registro somente quando precisar alterar o calendário operacional.</span>
        </div>

        <div class="task-header-actions">
            <button type="button" class="btn-add-type task-refresh-btn" id="btnRefreshCalendarDays">
                <span class="material-symbols-outlined">refresh</span>
                Atualizar
            </button>
        </div>
    </div>

    <div class="task-page-body">
        <div class="task-layout calendar-admin-panel">
            <div class="task-form-overlay" id="calendarFormOverlay" hidden></div>

            <form id="calendarDayForm" class="task-form-card calendar-day-form">
                <input type="hidden" id="calendarDayId" name="id">

                <div class="task-form-title">
                    <span class="material-symbols-outlined">event</span>
                    <div>
                        <h3 id="calendarFormTitle">Novo dia operacional</h3>
                        <p>Defina data, tipo e observação do calendário.</p>
                    </div>
                    <button type="button" class="task-form-close" id="btnCloseCalendarForm" title="Fechar formulário">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                <div class="task-form-body">
                    <div class="task-form-grid">
                        <label>
                            Data
                            <input type="date" id="calendarDayDate" name="calendar_date" required>
                        </label>

                        <label>
                            Tipo
                            <select id="calendarDayType" name="day_type" required>
                                <option value="holiday">Feriado</option>
                                <option value="recess">Recesso</option>
                                <option value="working_override">Dia útil excepcional</option>
                            </select>
                        </label>

                        <label class="task-field-wide">
                            Título
                            <input type="text" id="calendarDayTitle" name="title" maxlength="160" placeholder="Ex.: Recesso administrativo" required>
                        </label>

                        <label class="task-field-wide">
                            Observação
                            <input type="text" id="calendarDayDescription" name="description" maxlength="255" placeholder="Opcional">
                        </label>
                    </div>

                    <label class="task-toggle">
                        <input type="checkbox" id="calendarDayActive" name="active" checked>
                        <span>Ativo</span>
                    </label>
                </div>

                <div class="task-form-actions">
                    <button type="button" class="btn-secondary" id="btnClearCalendarDay">Limpar</button>
                    <button type="button" class="btn-secondary" id="btnCancelCalendarDay">Cancelar</button>
                    <button type="submit" class="btn-primary">
                        <span class="material-symbols-outlined">save</span>
                        Salvar dia
                    </button>
                </div>
            </form>

            <div class="task-table-card calendar-list-card">
                <div class="assign-table-topbar task-table-topbar">
                    <div class="assign-table-title">
                        <h3>Feriados e recessos</h3>
                        <span id="calendarDaysCount">0 registros</span>
                    </div>
                    <div class="task-table-actions calendar-list-actions">
                        <select id="calendarYearFilter" aria-label="Ano do calendário"></select>
                        <button type="button" class="btn-secondary" id="btnSeedCalendarHolidays">
                            <span class="material-symbols-outlined">event</span>
                            Carregar feriados fixos
                        </button>
                        <button type="button" class="btn-add-type" id="btnNewCalendarDay">
                            <span class="material-symbols-outlined">add</span>
                            Novo dia
                        </button>
                    </div>
                </div>

                <div class="calendar-summary-grid" id="calendarSummaryMetrics">
                    <div class="calendar-summary-item">
                        <span class="material-symbols-outlined">event</span>
                        <div>
                            <small>Feriados</small>
                            <strong>0</strong>
                        </div>
                    </div>
                    <div class="calendar-summary-item recess">
                        <span class="material-symbols-outlined">event_busy</span>
                        <div>
                            <small>Recessos</small>
                            <strong>0</strong>
                        </div>
                    </div>
                    <div class="calendar-summary-item working">
                        <span class="material-symbols-outlined">work_history</span>
                        <div>
                            <small>Dias úteis excepcionais</small>
                            <strong>0</strong>
                        </div>
                    </div>
                    <div class="calendar-summary-item next" id="calendarNextEvent">
                        <span class="material-symbols-outlined">event_available</span>
                        <div>
                            <small>Próximo evento</small>
                            <strong>Nenhum</strong>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="notifications-table assign-table calendar-days-table">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Tipo</th>
                                <th>Título</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody id="calendarDaysTableBody">
                            <tr>
                                <td colspan="5">
                                    <div class="empty-state">
                                        <span class="material-symbols-outlined">event_busy</span>
                                        <p>Nenhum dia cadastrado.</p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</details>
