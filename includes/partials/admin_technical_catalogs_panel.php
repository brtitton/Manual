<details class="server-accordion task-page-accordion admin-standard-accordion">
    <summary>
        <span class="material-symbols-outlined">lan</span>
        <div>
            <strong>Cadastros técnicos</strong>
            <small>Alimente patrimônio/MAC e estação/ponto de rede usados nas grids de remanejamento e apoio técnico.</small>
        </div>
    </summary>

    <div class="task-page-header">
        <div class="task-header-info">
            <strong>Base técnica de equipamentos e pontos</strong>
            <span>Use as listas como painel principal. Inclua ou edite registros quando precisar manter patrimônio, MAC, estação ou ponto de rede.</span>
        </div>

        <div class="task-header-actions">
            <button type="button" class="btn-add-type task-refresh-btn" id="btnRefreshTechnicalCatalogs">
                <span class="material-symbols-outlined">refresh</span>
                Atualizar
            </button>
        </div>
    </div>

    <div class="task-page-body">
        <div class="technical-catalog-panel">
            <div class="task-form-overlay" id="technicalFormOverlay" hidden></div>

            <form id="technicalAssetForm" class="task-form-card technical-catalog-form">
                <input type="hidden" id="technicalAssetId">

                <div class="task-form-title">
                    <span class="material-symbols-outlined">devices</span>
                    <div>
                        <h3 id="technicalAssetFormTitle">Novo patrimônio</h3>
                        <p>Use CSV no formato: patrimônio;mac;descrição;tipo.</p>
                    </div>
                    <button type="button" class="task-form-close" id="btnCloseTechnicalAssetForm" title="Fechar formulário">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                <div class="task-form-body">
                    <div class="task-form-grid">
                        <label>
                            Patrimônio
                            <input type="text" id="technicalAssetPatrimonio" maxlength="60" required>
                        </label>
                        <label>
                            MAC
                            <input type="text" id="technicalAssetMac" maxlength="40" placeholder="AA:BB:CC:DD:EE:FF" required>
                        </label>
                        <label>
                            Tipo
                            <input type="text" id="technicalAssetTipo" maxlength="80" placeholder="Notebook, desktop...">
                        </label>
                        <label>
                            Descrição
                            <input type="text" id="technicalAssetDescricao" maxlength="190">
                        </label>
                    </div>

                    <label class="task-toggle">
                        <input type="checkbox" id="technicalAssetAtivo" checked>
                        <span>Ativo</span>
                    </label>
                </div>

                <div class="task-form-actions">
                    <label class="btn-secondary technical-import-btn">
                        <span class="material-symbols-outlined">upload_file</span>
                        Importar CSV
                        <input type="file" id="technicalAssetCsv" accept=".csv,text/csv" hidden>
                    </label>
                    <button type="button" class="btn-secondary" id="btnClearTechnicalAsset">Limpar</button>
                    <button type="button" class="btn-secondary" id="btnCancelTechnicalAsset">Cancelar</button>
                    <button type="submit" class="btn-primary">
                        <span class="material-symbols-outlined">save</span>
                        Salvar patrimônio
                    </button>
                </div>
            </form>

            <form id="technicalPointForm" class="task-form-card technical-catalog-form">
                <input type="hidden" id="technicalPointId">

                <div class="task-form-title">
                    <span class="material-symbols-outlined">settings_ethernet</span>
                    <div>
                        <h3 id="technicalPointFormTitle">Novo ponto de rede</h3>
                        <p>Use CSV no formato: estação;ponto de rede;descrição.</p>
                    </div>
                    <button type="button" class="task-form-close" id="btnCloseTechnicalPointForm" title="Fechar formulário">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                <div class="task-form-body">
                    <div class="task-form-grid">
                        <label>
                            Estação
                            <input type="text" id="technicalPointEstacao" maxlength="20" placeholder="G140123" required>
                        </label>
                        <label>
                            Ponto de rede
                            <input type="text" id="technicalPointRede" maxlength="80" required>
                        </label>
                        <label class="task-field-wide">
                            Descrição
                            <input type="text" id="technicalPointDescricao" maxlength="190">
                        </label>
                    </div>

                    <label class="task-toggle">
                        <input type="checkbox" id="technicalPointAtivo" checked>
                        <span>Ativo</span>
                    </label>
                </div>

                <div class="task-form-actions">
                    <label class="btn-secondary technical-import-btn">
                        <span class="material-symbols-outlined">upload_file</span>
                        Importar CSV
                        <input type="file" id="technicalPointCsv" accept=".csv,text/csv" hidden>
                    </label>
                    <button type="button" class="btn-secondary" id="btnClearTechnicalPoint">Limpar</button>
                    <button type="button" class="btn-secondary" id="btnCancelTechnicalPoint">Cancelar</button>
                    <button type="submit" class="btn-primary">
                        <span class="material-symbols-outlined">save</span>
                        Salvar ponto
                    </button>
                </div>
            </form>

            <div class="task-table-card technical-catalog-list-card">
                <div class="assign-table-topbar task-table-topbar">
                    <div class="assign-table-title">
                        <h3>Dados técnicos disponíveis</h3>
                        <span id="technicalCatalogCount">0 registros</span>
                    </div>
                    <div class="task-table-actions technical-list-actions">
                        <input type="search" id="technicalCatalogSearch" placeholder="Buscar patrimônio, MAC, estação ou ponto">
                    </div>
                </div>

                <div class="technical-catalog-tables">
                    <details class="technical-list-section technical-catalog-subaccordion">
                        <summary class="technical-list-title">
                            <span class="material-symbols-outlined">devices</span>
                            <div>
                                <strong>Patrimônio e MAC</strong>
                                <small>Equipamentos usados na grid de remanejamento.</small>
                            </div>
                            <span class="material-symbols-outlined technical-section-caret">expand_more</span>
                        </summary>
                        <div class="technical-list-body">
                            <div class="technical-section-toolbar">
                                <div class="technical-section-format">
                                    <strong>Importação CSV</strong>
                                    <span>Formato: patrimônio;mac;descrição;tipo</span>
                                </div>
                                <div class="technical-section-actions">
                                    <button type="button" class="btn-secondary technical-section-action" id="btnImportTechnicalAssetCsv">
                                        <span class="material-symbols-outlined">upload_file</span>
                                        Importar CSV
                                    </button>
                                    <button type="button" class="btn-secondary technical-section-action" id="btnNewTechnicalAsset">
                                        <span class="material-symbols-outlined">add</span>
                                        Novo patrimônio
                                    </button>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="notifications-table assign-table technical-catalog-table">
                                    <thead>
                                        <tr>
                                            <th>Patrimônio</th>
                                            <th>MAC</th>
                                            <th>Tipo</th>
                                            <th>Status</th>
                                            <th>Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody id="technicalAssetsTableBody">
                                        <tr>
                                            <td colspan="5">
                                                <div class="empty-state">
                                                    <span class="material-symbols-outlined">devices</span>
                                                    <p>Nenhum patrimônio cadastrado.</p>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </details>

                    <details class="technical-list-section technical-catalog-subaccordion">
                        <summary class="technical-list-title">
                            <span class="material-symbols-outlined">settings_ethernet</span>
                            <div>
                                <strong>Estação de Trabalho e Ponto de Rede</strong>
                                <small>Estações e pontos usados para origem e destino.</small>
                            </div>
                            <span class="material-symbols-outlined technical-section-caret">expand_more</span>
                        </summary>
                        <div class="technical-list-body">
                            <div class="technical-section-toolbar">
                                <div class="technical-section-format">
                                    <strong>Importação CSV</strong>
                                    <span>Formato: estação;ponto de rede;descrição</span>
                                </div>
                                <div class="technical-section-actions">
                                    <button type="button" class="btn-secondary technical-section-action" id="btnImportTechnicalPointCsv">
                                        <span class="material-symbols-outlined">upload_file</span>
                                        Importar CSV
                                    </button>
                                    <button type="button" class="btn-add-type technical-section-action" id="btnNewTechnicalPoint">
                                        <span class="material-symbols-outlined">add</span>
                                        Novo ponto
                                    </button>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="notifications-table assign-table technical-catalog-table">
                                    <thead>
                                        <tr>
                                            <th>Estação</th>
                                            <th>Ponto de rede</th>
                                            <th>Descrição</th>
                                            <th>Status</th>
                                            <th>Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody id="technicalPointsTableBody">
                                        <tr>
                                            <td colspan="5">
                                                <div class="empty-state">
                                                    <span class="material-symbols-outlined">settings_ethernet</span>
                                                    <p>Nenhum ponto cadastrado.</p>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </details>
                </div>
            </div>
        </div>
    </div>
</details>
