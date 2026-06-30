<div class="sla-config-panel">
    <div class="sla-config-hero">
        <div class="sla-config-title">
            <span class="material-symbols-outlined">timer</span>
            <div>
                <h2>SLA por tipo e prioridade</h2>
                <p>Defina prazos por tipo de chamado e nível de prioridade. Os valores alimentam a fila de chamados, indicadores e alertas de vencimento.</p>
            </div>
        </div>
        <div class="sla-config-actions">
            <button class="btn-secondary" id="btnRefreshSlaRules" type="button">
                <span class="material-symbols-outlined">refresh</span>
                Atualizar
            </button>
            <button class="btn-add-type" id="btnSaveSlaRules" type="button">
                <span class="material-symbols-outlined">save</span>
                Salvar SLA
            </button>
        </div>
    </div>

    <div class="sla-summary-grid" aria-label="Resumo das prioridades de SLA">
        <div class="sla-summary-card high">
            <span>Alta</span>
            <strong>Atendimento crítico</strong>
            <small>Use prazos curtos para impacto direto no trabalho.</small>
        </div>
        <div class="sla-summary-card medium">
            <span>Média</span>
            <strong>Atendimento padrão</strong>
            <small>Use para solicitações importantes sem paralisação.</small>
        </div>
        <div class="sla-summary-card low">
            <span>Baixa</span>
            <strong>Atendimento planejado</strong>
            <small>Use para demandas programáveis e menor urgência.</small>
        </div>
    </div>

    <div class="sla-config-table-card">
        <div class="sla-table-title">
            <div>
                <h3>Matriz de prazos</h3>
                <p>Informe os prazos em horas. O limite aceito é de 1 até 8760 horas.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="notifications-table sla-config-table">
                <thead>
                    <tr>
                        <th>Tipo de chamado</th>
                        <th>Alta</th>
                        <th>Média</th>
                        <th>Baixa</th>
                    </tr>
                </thead>
                <tbody id="slaRulesTableBody">
                    <tr>
                        <td colspan="4">
                            <div class="sla-loading-state">
                                <span class="material-symbols-outlined">hourglass_top</span>
                                Carregando regras de SLA...
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
