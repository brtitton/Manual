                <!-- ABA TAREFAS -->
                <div id="tarefas" class="content-section">
                    <details class="task-page-accordion">
                        <summary>
                            <span class="material-symbols-outlined">event_repeat</span>
                            <div>
                                <h2>Agendamento de Tarefas</h2>
                                <p>Programe rotinas administrativas e acompanhe execuções, arquivos gerados e falhas.</p>
                            </div>
                            <button type="button" class="btn-add-type admin-section-back" id="btnTarefasVoltar" style="margin-left:auto;margin-right:8px;">
                                <span class="material-symbols-outlined">arrow_back</span>
                                Voltar
                            </button>
                            <span class="material-symbols-outlined task-accordion-caret">expand_more</span>
                        </summary>
                        <div class="task-page-header">
                            <div class="task-header-info">
                                <strong>Rotinas administrativas</strong>
                                <span>Use a lista como painel principal. Crie ou edite uma tarefa quando precisar alterar frequência, horário ou e-mail.</span>
                            </div>

                            <div class="task-header-actions">
                                <button class="btn-add-type task-refresh-btn" id="btnRefreshTasks" type="button">
                                    <span class="material-symbols-outlined">refresh</span>
                                    Atualizar
                                </button>
                            </div>
                        </div>
                        <div class="task-page-body">
                    <div class="task-layout">
                        <div class="task-form-overlay" id="taskFormOverlay" hidden></div>
                        <form id="taskForm" class="task-form-card">
                            <input type="hidden" id="taskId" name="id">

                            <div class="task-form-title">
                                <span class="material-symbols-outlined">event_repeat</span>
                                <div>
                                    <h3 id="taskFormTitle">Nova tarefa agendada</h3>
                                    <p>Defina o tipo, frequência e horário da rotina.</p>
                                </div>
                                <button type="button" class="task-form-close" id="btnCloseTaskForm" title="Fechar formulário">
                                    <span class="material-symbols-outlined">close</span>
                                </button>
                            </div>

                            <div class="task-form-body">
                                <div class="task-form-grid">
                                    <label class="task-field-wide">
                                        Nome da tarefa
                                        <input type="text" id="taskName" name="name" maxlength="160" required>
                                    </label>

                                    <label class="task-field-wide">
                                        Tipo de tarefa
                                        <select id="taskKey" name="task_key" required>
                                            <option value="weekly_ticket_summary">Relatório semanal de chamados</option>
                                            <option value="weekly_database_backup">Backup semanal dos dados</option>
                                            <option value="daily_open_tickets_summary">Resumo diário de chamados abertos</option>
                                            <option value="monthly_knowledge_base_summary">Relatório mensal da base de conhecimento</option>
                                            <option value="weekly_audit_summary">Relatório semanal de auditoria</option>
                                            <option value="weekly_kb_opportunities_summary">Oportunidades semanais para KB</option>
                                            <option value="system_version_manifest">Extrato de versão do sistema</option>
                                            <option value="access_peak_report">Relatório de horários de acesso</option>
                                            <option value="logs_retention_cleanup">Expurgo de logs antigos (manutenção)</option>
                                        </select>
                                    </label>

                                    <label>
                                        Frequência
                                        <select id="taskFrequency" name="frequency">
                                            <option value="weekly">Semanal</option>
                                            <option value="daily">Diária</option>
                                            <option value="monthly">Mensal</option>
                                        </select>
                                    </label>

                                    <label>
                                        Dia da semana
                                        <select id="taskDayOfWeek" name="day_of_week">
                                            <option value="1">Segunda-feira</option>
                                            <option value="2">Terça-feira</option>
                                            <option value="3">Quarta-feira</option>
                                            <option value="4">Quinta-feira</option>
                                            <option value="5">Sexta-feira</option>
                                            <option value="6">Sábado</option>
                                            <option value="0">Domingo</option>
                                        </select>
                                    </label>

                                    <label class="task-field-small">
                                        Dia do mês
                                        <input type="number" id="taskDayOfMonth" name="day_of_month" min="1" max="28" placeholder="1 a 28">
                                    </label>

                                    <label class="task-field-small">
                                        Horário
                                        <input type="time" id="taskRunTime" name="run_time" value="08:00" required>
                                    </label>

                                    <label class="task-field-wide">
                                        Encaminhar por e-mail
                                        <input type="text" id="taskEmailTo" name="email_to" maxlength="255" placeholder="email@dominio.com.br; outro@dominio.com.br">
                                        <small>Opcional. Separe múltiplos destinatários por ponto e vírgula.</small>
                                    </label>
                                </div>

                                <label class="task-description-field">
                                    Descrição
                                    <textarea id="taskDescription" name="description" rows="3"></textarea>
                                </label>

                                <label class="task-toggle">
                                    <input type="checkbox" id="taskActive" name="active" checked>
                                    <span>Ativa</span>
                                </label>
                            </div>

                            <div class="task-form-actions">
                                <button type="button" class="btn-secondary" id="btnClearTask">Limpar</button>
                                <button type="button" class="btn-secondary" id="btnCancelTask">Cancelar</button>
                                <button type="submit" class="btn-primary" id="btnSaveTask">
                                    <span class="material-symbols-outlined">save</span>
                                    Salvar tarefa
                                </button>
                            </div>
                        </form>

                        <div class="task-table-card">
                            <div class="assign-table-topbar task-table-topbar">
                                <div class="assign-table-title">
                                    <h3>Tarefas agendadas</h3>
                                    <span id="tasksTableCount">0 registros</span>
                                </div>
                                <div class="task-table-actions">
                                    <button class="btn-add-type" id="btnNewTask" type="button">
                                        <span class="material-symbols-outlined">add</span>
                                        Nova tarefa
                                    </button>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="notifications-table assign-table" id="tasksTable">
                                    <thead>
                                        <tr>
                                            <th>Tarefa</th>
                                            <th>Frequência</th>
                                            <th>Próxima execução</th>
                                            <th>Última execução</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tasksTableBody">
                                        <tr>
                                            <td colspan="5">
                                                <div class="empty-state">
                                                    <span class="material-symbols-outlined">event_busy</span>
                                                    <p>Nenhuma tarefa cadastrada.</p>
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
                </div>

