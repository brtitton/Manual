                <!-- ABA CHECK SERVIDOR -->
                <div id="checkServidor" class="content-section">
                    <div class="server-check-panel">
                        <div class="server-check-header">
                            <div class="server-check-title">
                                <span class="material-symbols-outlined server-check-icon">health_and_safety</span>
                                <div>
                                    <h2>Check servidor</h2>
                                    <p>Valide permissões, extensões PHP, timezone, banco, APIs internas, exportações, SMTP, uploads e preparação para cron no Linux.</p>
                                </div>
                            </div>
                        </div>

                        <div class="server-accordion-list">
                            <details class="server-accordion">
                                <summary>
                                    <span class="material-symbols-outlined">monitor_heart</span>
                                    <div>
                                        <strong>Diagnóstico do Servidor</strong>
                                        <small>Execute check técnico, permissões, extensões, referências internas e cron.</small>
                                    </div>
                                </summary>
                                <div class="server-accordion-body">
                                    <div class="server-check-actions">
                                        <button type="button" class="btn-add-type" id="btnRunServerCheck">
                                            <span class="material-symbols-outlined">play_arrow</span>
                                            Executar check
                                        </button>
                                    </div>

                                    <div class="server-check-summary">
                                        <div class="server-check-summary-card ok">
                                            <span class="material-symbols-outlined">check_circle</span>
                                            <small>OK</small>
                                            <strong id="serverCheckOk">0</strong>
                                        </div>
                                        <div class="server-check-summary-card warning">
                                            <span class="material-symbols-outlined">warning</span>
                                            <small>Avisos</small>
                                            <strong id="serverCheckWarning">0</strong>
                                        </div>
                                        <div class="server-check-summary-card error">
                                            <span class="material-symbols-outlined">error</span>
                                            <small>Erros</small>
                                            <strong id="serverCheckError">0</strong>
                                        </div>
                                    </div>

                                    <div class="server-check-meta" id="serverCheckMeta">
                                        <div class="server-check-meta-head">
                                            <span class="material-symbols-outlined">info</span>
                                            <div>
                                                <strong>Ambiente ainda não analisado</strong>
                                                <small>Clique em Executar check para carregar o diagnóstico.</small>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="server-check-risks" id="serverCheckRisks">
                                        <div class="server-risk-board-head">
                                            <span class="material-symbols-outlined">gpp_maybe</span>
                                            <div>
                                                <strong>Riscos do Projeto</strong>
                                                <small>Clique em Executar check para verificar arquivos expostos, backups, proteções e permissões.</small>
                                            </div>
                                        </div>
                                        <div class="server-risk-empty">
                                            <span class="material-symbols-outlined">info</span>
                                            <small>Aguardando análise do ambiente.</small>
                                        </div>
                                    </div>

                                    <div class="server-check-list" id="serverCheckList">
                                        <div class="empty-state">
                                            <span class="material-symbols-outlined">monitor_heart</span>
                                            <p>Execute o check para listar as validações do ambiente.</p>
                                        </div>
                                    </div>

                                    <div class="server-check-cron" id="serverCheckCron" style="display:none;">
                                        <h3>Comando sugerido para cron</h3>
                                        <code></code>
                                    </div>
                                </div>
                            </details>

                            <details class="server-accordion">
                                <summary>
                                    <span class="material-symbols-outlined">fact_check</span>
                                    <div>
                                        <strong>Extrato de Versão</strong>
                                        <small>Gere e consulte o manifesto técnico da versão atual.</small>
                                    </div>
                                </summary>
                                <div class="server-accordion-body">
                                    <div class="server-check-actions">
                                        <button type="button" class="btn-add-type" id="btnGenerateSystemManifest">
                                            <span class="material-symbols-outlined">description</span>
                                            Gerar extrato
                                        </button>
                                        <button type="button" class="btn-secondary" id="btnLoadSystemManifest">
                                            <span class="material-symbols-outlined">history</span>
                                            Último extrato
                                        </button>
                                    </div>
                                    <div class="server-check-export" id="serverManifestExport" style="display:none;"></div>
                                </div>
                            </details>

                            <details class="server-accordion" id="technicalExportsAccordion">
                                <summary>
                                    <span class="material-symbols-outlined">inventory_2</span>
                                    <div>
                                        <strong>Exportações Técnicas</strong>
                                        <small>Backup SQL, comparação de bancos e inventário técnico.</small>
                                    </div>
                                </summary>
                                <div class="server-accordion-body">
                                    <section class="technical-exports-gate" id="technicalExportsGate">
                                        <span class="material-symbols-outlined">lock</span>
                                        <div>
                                            <strong>Área protegida</strong>
                                            <p>Confirme sua senha para acessar exportações, comparações de banco e inventários técnicos nesta sessão.</p>
                                        </div>
                                        <div class="technical-exports-auth">
                                            <input type="password" id="technicalExportsPassword" placeholder="Senha do usuário logado" autocomplete="current-password">
                                            <button type="button" class="btn-add-type" id="btnUnlockTechnicalExports">
                                                <span class="material-symbols-outlined">lock_open</span>
                                                Liberar acesso
                                            </button>
                                        </div>
                                    </section>

                                    <div class="technical-exports-content" id="technicalExportsContent" hidden>
                                        <div class="technical-subaccordion-list">
                                        <details class="technical-subaccordion">
                                            <summary>
                                                <span class="material-symbols-outlined">storage</span>
                                                <div>
                                                    <strong>Exportação do Projeto e da Base de Dados</strong>
                                                    <small>Gere o pacote do projeto e a base completa em .sql para backup ou comparação.</small>
                                                </div>
                                            </summary>
                                            <div class="technical-subaccordion-body">
                                                <div class="server-check-actions">
                                                    <button type="button" class="btn-add-type btn-database-export" id="btnExportDatabase">
                                                        <span class="material-symbols-outlined">storage</span>
                                                        Exportar base .sql
                                                    </button>
                                                    <button type="button" class="btn-add-type btn-project-export" id="btnExportProjectTechnical">
                                                        <span class="material-symbols-outlined">inventory_2</span>
                                                        Exportar projeto
                                                    </button>
                                                    <button type="button" class="btn-add-type btn-data-export" id="btnExportDataTechnical">
                                                        <span class="material-symbols-outlined">folder_zip</span>
                                                        Exportar dados
                                                    </button>
                                                </div>
                                                <label class="export-include-data-opt" for="chkIncludeDataTechnical">
                                                    <input type="checkbox" id="chkIncludeDataTechnical">
                                                    <span>Projeto completo — incluir pastas de dados (<code>uploads/</code> e imagens da Base de Conhecimento)</span>
                                                </label>
                                                <div class="server-check-export" id="serverCheckExport" style="display:none;"></div>
                                                <div class="server-check-export" id="serverTechnicalProjectExport" style="display:none;"></div>
                                                <div class="server-check-export" id="serverTechnicalDataExport" style="display:none;"></div>
                                            </div>
                                        </details>

                                        <details class="technical-subaccordion">
                                            <summary>
                                                <span class="material-symbols-outlined">difference</span>
                                                <div>
                                                    <strong>Comparação de Bancos</strong>
                                                    <small>Compare produção e desenvolvimento para gerar SQL conservador de ajuste.</small>
                                                </div>
                                            </summary>
                                            <div class="technical-subaccordion-body">
                                                <div class="database-diff-card">
                                                    <div class="database-diff-title">
                                                        <span class="material-symbols-outlined">difference</span>
                                                        <div>
                                                            <strong>Comparar bancos de dados</strong>
                                                            <p>Envie a estrutura da produção e a estrutura do desenvolvimento para revisar diferenças de tabelas, colunas e índices.</p>
                                                        </div>
                                                    </div>
                                                    <div class="database-diff-grid">
                                                        <div class="fu-card fu-card--green" id="fuCardDbProd">
                                                            <div class="fu-card-header">
                                                                <span class="material-symbols-outlined">cloud</span>
                                                                <div>
                                                                    <strong>Banco em produção</strong>
                                                                    <small>Arquivo atual do servidor em produção (.sql ou .zip)</small>
                                                                </div>
                                                            </div>
                                                            <label class="fu-card-label">
                                                                <span class="material-symbols-outlined" id="databaseDiffProductionIcon">upload_file</span>
                                                                <span id="databaseDiffProductionName">Selecionar arquivo</span>
                                                                <input type="file" id="databaseDiffProduction" accept=".sql,.zip" style="display:none">
                                                            </label>
                                                        </div>
                                                        <div class="fu-card fu-card--blue" id="fuCardDbDev">
                                                            <div class="fu-card-header">
                                                                <span class="material-symbols-outlined">computer</span>
                                                                <div>
                                                                    <strong>Banco em desenvolvimento</strong>
                                                                    <small>Arquivo da nova versão para gerar o ajuste (.sql ou .zip)</small>
                                                                </div>
                                                            </div>
                                                            <label class="fu-card-label">
                                                                <span class="material-symbols-outlined" id="databaseDiffDevelopmentIcon">upload_file</span>
                                                                <span id="databaseDiffDevelopmentName">Selecionar arquivo</span>
                                                                <input type="file" id="databaseDiffDevelopment" accept=".sql,.zip" style="display:none">
                                                            </label>
                                                        </div>
                                                    </div>
                                                    <div class="database-diff-actions">
                                                        <button type="button" class="btn-add-type btn-database-diff" id="btnAnalyzeDatabaseDiff">
                                                            <span class="material-symbols-outlined">rule_settings</span>
                                                            Analisar diferenças
                                                        </button>
                                                    </div>
                                                    <div id="databaseDiffResult" style="display:none;"></div>
                                                </div>
                                            </div>
                                        </details>

                                        <details class="technical-subaccordion">
                                            <summary>
                                                <span class="material-symbols-outlined">schema</span>
                                                <div>
                                                    <strong>Inventário do Banco no Projeto</strong>
                                                    <small>Varre o código e identifica onde tabelas e campos são utilizados.</small>
                                                </div>
                                            </summary>
                                            <div class="technical-subaccordion-body">
                                                <div class="server-check-actions">
                                                    <button type="button" class="btn-add-type btn-database-inventory" id="btnRunDatabaseInventory">
                                                        <span class="material-symbols-outlined">manage_search</span>
                                                        Analisar uso das tabelas
                                                    </button>
                                                </div>
                                                <div id="databaseInventoryResult" style="display:none;"></div>
                                            </div>
                                        </details>
                                        </div>
                                    </div>
                                </div>
                            </details>

                            <details class="server-accordion">
                                <summary>
                                    <span class="material-symbols-outlined">compare_arrows</span>
                                    <div>
                                        <strong>Comparador de Ambientes</strong>
                                        <small>Compare dev × prod arquivo por arquivo e gere o patch de atualização.</small>
                                    </div>
                                </summary>
                                <div class="server-accordion-body">
                                    <?php require __DIR__ . '/admin_env_compare_panel.php'; ?>
                                </div>
                            </details>

                            <details class="server-accordion">
                                <summary>
                                    <span class="material-symbols-outlined">manage_search</span>
                                    <div>
                                        <strong>Integridade do Registry de Módulos</strong>
                                        <small>Detecta arquivos órfãos, paths fantasma e tabelas sem módulo.</small>
                                    </div>
                                    <span id="regAuditBadge" style="display:none;margin-left:auto;background:#ef4444;color:#fff;border-radius:999px;padding:1px 8px;font-size:0.75rem;font-weight:700;"></span>
                                </summary>
                                <div class="server-accordion-body">
                                    <?php require __DIR__ . '/admin_registry_audit_panel.php'; ?>
                                </div>
                            </details>

                            <details class="server-accordion">
                                <summary>
                                    <span class="material-symbols-outlined">system_update_alt</span>
                                    <div>
                                        <strong>Atualização de Sistema</strong>
                                        <small>Gerar/importar pacote oficial, validar integridade e preparar aplicação controlada.</small>
                                    </div>
                                </summary>
                                <div class="server-accordion-body">
                                    <section class="system-update-panel" id="serverUpdatePanel">
                                        <div class="system-update-head">
                                            <div>
                                                <strong>Fluxo seguro de atualização</strong>
                                                <p>Use pacote oficial com checksums para analisar riscos, preparar backups e aplicar somente após validação.</p>
                                            </div>
                                            <button type="button" class="btn-secondary" id="btnCloseSystemUpdate" style="display:none;">
                                                <span class="material-symbols-outlined">close</span>
                                                Fechar
                                            </button>
                                        </div>

                                        <div class="system-update-flow">
                                            <details class="system-update-step">
                                                <summary>
                                                    <span class="system-update-step-number">1</span>
                                                    <div>
                                                        <strong>Exportar projeto, base de dados e pacote oficial</strong>
                                                        <small>Primeiro exporte o projeto atual e a base .sql; depois gere o pacote oficial com estrutura SQL, manifesto e checksums SHA-256.</small>
                                                    </div>
                                                </summary>
                                                <div class="system-update-step-body">
                                                    <!-- SUB-PASSO 1: Exportar projeto completo -->
                                                    <div class="system-update-official-actions system-update-project-export">
                                                        <span class="sua-step-badge">1</span>
                                                        <div class="sua-info">
                                                            <strong>Exportar projeto atual (completo)</strong>
                                                            <p>Gere uma cópia compactada de todo o projeto antes de criar o pacote oficial.</p>
                                                            <label class="export-include-data-opt" for="chkIncludeDataUpdate">
                                                                <input type="checkbox" id="chkIncludeDataUpdate">
                                                                <span>Projeto completo — incluir pastas de dados (<code>uploads/</code> e imagens da Base de Conhecimento)</span>
                                                            </label>
                                                        </div>
                                                        <button type="button" class="btn-add-type btn-project-export" id="btnExportProjectUpdate">
                                                            <span class="material-symbols-outlined">inventory_2</span>
                                                            Exportar projeto
                                                        </button>
                                                    </div>
                                                    <div class="server-check-export" id="serverProjectExport" style="display:none;"></div>

                                                    <!-- SUB-PASSO 2: Exportar por módulo (somente alterados) -->
                                                    <div class="system-update-official-actions sua-module-export-row">
                                                        <span class="sua-step-badge sua-badge-highlight">2</span>
                                                        <div class="sua-info">
                                                            <strong>Exportar por módulo — somente alterados</strong>
                                                            <p>Selecione módulos e baixe apenas os arquivos novos ou modificados, preservando a estrutura de diretórios.</p>
                                                        </div>
                                                        <button type="button" class="btn-add-type" id="btnOpenModuleExport">
                                                            <span class="material-symbols-outlined">package_2</span>
                                                            Exportar módulos
                                                        </button>
                                                    </div>

                                                    <!-- Painel inline de exportação por módulo -->
                                                    <div id="suaModuleExportPanel" class="sua-module-export-panel" style="display:none;">
                                                        <div class="sua-mep-toolbar">
                                                            <div class="sua-mep-filters">
                                                                <button class="sua-mep-filter active" data-mep-filter="all" type="button">Todos</button>
                                                                <button class="sua-mep-filter" data-mep-filter="changed" type="button">
                                                                    <span class="sua-dot sua-dot-new"></span>Com alterações
                                                                </button>
                                                            </div>
                                                            <div class="sua-mep-file-filter">
                                                                <span>Exportar:</span>
                                                                <label><input type="radio" name="suaMepFileFilter" value="all" checked> Todos os arquivos</label>
                                                                <label><input type="radio" name="suaMepFileFilter" value="changed"> Somente alterados</label>
                                                            </div>
                                                            <div class="sua-mep-sel-actions">
                                                                <button class="sua-mep-link" id="suaMepSelectAll" type="button">Todos</button>
                                                                <span>|</span>
                                                                <button class="sua-mep-link" id="suaMepSelectChanged" type="button">Com alterações</button>
                                                                <span>|</span>
                                                                <button class="sua-mep-link" id="suaMepClear" type="button">Limpar</button>
                                                            </div>
                                                        </div>

                                                        <div class="sua-mep-loading" id="suaMepLoading">
                                                            <div class="sua-mep-spinner"></div>
                                                            <span>Analisando módulos...</span>
                                                        </div>

                                                        <div class="sua-mep-grid" id="suaMepGrid" style="display:none;"></div>

                                                        <div class="sua-mep-footer" id="suaMepFooter" style="display:none;">
                                                            <span id="suaMepFooterText">Nenhum módulo selecionado</span>
                                                            <button type="button" class="btn-add-type" id="suaMepExportBtn">
                                                                <span class="material-symbols-outlined">download</span>
                                                                Baixar ZIP
                                                            </button>
                                                        </div>
                                                    </div>

                                                    <!-- SUB-PASSO 3: Exportar base de dados -->
                                                    <div class="system-update-official-actions system-update-database-export">
                                                        <span class="sua-step-badge">3</span>
                                                        <div class="sua-info">
                                                            <strong>Exportar base de dados atual</strong>
                                                            <p>Gere um arquivo SQL completo da base atual para backup e conferência.</p>
                                                        </div>
                                                        <button type="button" class="btn-add-type btn-database-export" id="btnExportDatabaseUpdate">
                                                            <span class="material-symbols-outlined">storage</span>
                                                            Exportar base .sql
                                                        </button>
                                                    </div>
                                                    <div class="server-check-export" id="serverUpdateDatabaseExport" style="display:none;"></div>

                                                    <!-- SUB-PASSO 4: Gerar pacote oficial -->
                                                    <div class="system-update-official-actions">
                                                        <span class="sua-step-badge">4</span>
                                                        <div class="sua-info">
                                                            <strong>Gerar pacote oficial da versão atual</strong>
                                                            <p>Use para transportar atualização com estrutura padronizada.</p>
                                                        </div>
                                                        <button type="button" class="btn-add-type" id="btnExportUpdatePackage">
                                                            <span class="material-symbols-outlined">verified</span>
                                                            Gerar pacote oficial
                                                        </button>
                                                    </div>
                                                    <div id="systemUpdatePackageExport"></div>
                                                </div>
                                            </details>

                                            <details class="system-update-step">
                                                <summary>
                                                    <span class="system-update-step-number">2</span>
                                                    <div>
                                                        <strong>Importar e analisar pacote</strong>
                                                        <small>Valida integridade, arquivos, SQL, funções internas e compatibilidade.</small>
                                                    </div>
                                                </summary>
                                                <div class="system-update-step-body">
                                                    <form class="system-update-form" id="systemUpdateForm" enctype="multipart/form-data">
                                                        <div class="fu-card fu-card--blue" id="fuCardUpdatePkg" style="margin-bottom:12px;">
                                                            <div class="fu-card-header">
                                                                <span class="material-symbols-outlined">inventory_2</span>
                                                                <div>
                                                                    <strong>Pacote oficial de atualização</strong>
                                                                    <small>Arquivo .zip gerado pelo exportador de pacote oficial</small>
                                                                </div>
                                                            </div>
                                                            <label class="fu-card-label">
                                                                <span class="material-symbols-outlined" id="systemUpdatePackageIcon">upload_file</span>
                                                                <span id="systemUpdatePackageName">Selecionar arquivo .zip</span>
                                                                <input type="file" id="systemUpdatePackage" name="update_package" accept=".zip" required style="display:none">
                                                            </label>
                                                        </div>

                                                        <details class="system-update-advanced" id="systemUpdateAdvanced">
                                                            <summary>
                                                                <span class="material-symbols-outlined">tune</span>
                                                                <div>
                                                                    <strong>Modo avançado</strong>
                                                                    <small>Use estrutura SQL separada quando não houver pacote oficial.</small>
                                                                </div>
                                                            </summary>
                                                            <div class="system-update-advanced-body">
                                                                <label>
                                                                    Estrutura do banco da nova versão (.sql)
                                                                    <input type="file" name="update_schema" accept=".sql">
                                                                </label>
                                                                <div class="system-update-schema-actions">
                                                                    <div>
                                                                        <strong>Estrutura atual do banco</strong>
                                                                        <p>Gere apenas a estrutura da base atual, sem dados.</p>
                                                                    </div>
                                                                    <button type="button" class="btn-secondary" id="btnExportDatabaseSchema">
                                                                        <span class="material-symbols-outlined">download</span>
                                                                        Exportar estrutura atual
                                                                    </button>
                                                                </div>
                                                                <div id="systemUpdateCurrentSchemaStatus"></div>
                                                            </div>
                                                        </details>

                                                        <button type="submit" class="btn-add-type system-update-submit">
                                                            <span class="material-symbols-outlined">rule_settings</span>
                                                            Analisar pacote
                                                        </button>
                                                    </form>
                                                    <div class="system-update-result" id="systemUpdateResult"></div>
                                                </div>
                                            </details>

                                            <details class="system-update-step" id="systemUpdateDbStep">
                                                <summary>
                                                    <span class="system-update-step-number">3</span>
                                                    <div>
                                                        <strong>Análise de banco de dados</strong>
                                                        <small>Compare dois dumps SQL (DEV × PROD) e gere automaticamente o script de migração com ALTER TABLE prontos para o phpMyAdmin.</small>
                                                    </div>
                                                </summary>
                                                <div class="system-update-step-body">

                                                    <!-- Formulário de upload dos dois dumps -->
                                                    <form id="dbDumpCompareForm" enctype="multipart/form-data">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>">

                                                        <div class="dbc-upload-row">
                                                            <div class="dbc-upload-card dbc-dev">
                                                                <div class="dbc-upload-label">
                                                                    <span class="material-symbols-outlined">computer</span>
                                                                    <div>
                                                                        <strong>Dump DEV</strong>
                                                                        <small>Banco de desenvolvimento (.sql)</small>
                                                                    </div>
                                                                </div>
                                                                <label class="dbc-file-btn" id="dbcDevLabel">
                                                                    <span class="material-symbols-outlined">upload_file</span>
                                                                    <span id="dbcDevName">Selecionar arquivo</span>
                                                                    <input type="file" name="dump_dev" id="dbcDevFile" accept=".sql" required style="display:none">
                                                                </label>
                                                            </div>

                                                            <div class="dbc-upload-arrow">
                                                                <span class="material-symbols-outlined">compare_arrows</span>
                                                            </div>

                                                            <div class="dbc-upload-card dbc-prod">
                                                                <div class="dbc-upload-label">
                                                                    <span class="material-symbols-outlined">cloud</span>
                                                                    <div>
                                                                        <strong>Dump PRODUÇÃO</strong>
                                                                        <small>Banco de produção (.sql)</small>
                                                                    </div>
                                                                </div>
                                                                <label class="dbc-file-btn" id="dbcProdLabel">
                                                                    <span class="material-symbols-outlined">upload_file</span>
                                                                    <span id="dbcProdName">Selecionar arquivo</span>
                                                                    <input type="file" name="dump_prod" id="dbcProdFile" accept=".sql" required style="display:none">
                                                                </label>
                                                            </div>
                                                        </div>

                                                        <div class="dbc-actions">
                                                            <button type="submit" class="btn-add-type" id="dbcCompareBtn">
                                                                <span class="material-symbols-outlined">manage_search</span>
                                                                Analisar diferenças
                                                            </button>
                                                        </div>
                                                    </form>

                                                    <!-- Resultado -->
                                                    <div id="dbcResult" style="display:none;">

                                                        <!-- Resumo -->
                                                        <div class="dbc-summary" id="dbcSummary"></div>

                                                        <!-- Badge idêntico -->
                                                        <div class="dbc-identical" id="dbcIdentical" style="display:none;">
                                                            <span class="material-symbols-outlined">check_circle</span>
                                                            <div>
                                                                <strong>Bancos idênticos</strong>
                                                                <p>Nenhuma diferença estrutural encontrada. DEV e Produção estão sincronizados.</p>
                                                            </div>
                                                        </div>

                                                        <!-- Download do SQL de migração -->
                                                        <div class="dbc-migration-bar" id="dbcMigrationBar" style="display:none;">
                                                            <div class="dbc-migration-info">
                                                                <span class="material-symbols-outlined">description</span>
                                                                <div>
                                                                    <strong>Script de migração gerado</strong>
                                                                    <small id="dbcMigrationSize"></small>
                                                                </div>
                                                            </div>
                                                            <button type="button" class="btn-add-type" id="dbcDownloadBtn">
                                                                <span class="material-symbols-outlined">download</span>
                                                                Baixar SQL de migração
                                                            </button>
                                                        </div>

                                                        <!-- Tabelas com diferenças -->
                                                        <div id="dbcDiffList"></div>

                                                        <!-- Tabelas novas -->
                                                        <div id="dbcNewTables"></div>

                                                        <!-- Tabelas idênticas (collapsible) -->
                                                        <details class="dbc-identical-tables" id="dbcIdenticalDetails" style="display:none;">
                                                            <summary>
                                                                <span class="material-symbols-outlined">check</span>
                                                                <span id="dbcIdenticalCount"></span> tabelas sem diferença
                                                            </summary>
                                                            <div id="dbcIdenticalList" class="dbc-identical-list"></div>
                                                        </details>

                                                    </div><!-- /#dbcResult -->

                                                </div>
                                            </details>

                                            <details class="system-update-step" id="systemUpdateModuleDetailStep">
                                                <summary>
                                                    <span class="system-update-step-icon">
                                                        <span class="material-symbols-outlined">hub</span>
                                                    </span>
                                                    <div>
                                                        <strong>Detalhamento Módulo — Banco de Dados e Arquivos</strong>
                                                        <small>Visualize quais tabelas e arquivos cada módulo do sistema utiliza. Útil para planejar atualizações e entender impactos.</small>
                                                    </div>
                                                </summary>
                                                <div class="system-update-step-body">
                                                    <div class="module-detail-toolbar">
                                                        <div class="module-detail-toolbar-info">
                                                            <span class="material-symbols-outlined">schema</span>
                                                            <div>
                                                                <strong>Inventário por módulo</strong>
                                                                <p>Mapeia automaticamente tabelas do banco e arquivos PHP/JS/SQL de cada módulo registrado no sistema.</p>
                                                            </div>
                                                        </div>
                                                        <button type="button" class="btn-add-type" id="btnRunModuleDetailInventory">
                                                            <span class="material-symbols-outlined">manage_search</span>
                                                            Analisar módulos
                                                        </button>
                                                    </div>
                                                    <div id="moduleDetailResult">
                                                        <div class="empty-state">
                                                            <span class="material-symbols-outlined">hub</span>
                                                            <p>Clique em <strong>Analisar módulos</strong> para mapear banco de dados e arquivos por módulo.</p>
                                                        </div>
                                                    </div>
                                                </div>
                                            </details>

                                            <details class="system-update-step" id="systemUpdateSafeCycleStep">
                                                <summary>
                                                    <span class="system-update-step-number">4</span>
                                                    <div>
                                                        <strong>Preparar ciclo seguro</strong>
                                                        <small>Depois da análise, gere backups e plano de simulação antes de qualquer aplicação real.</small>
                                                    </div>
                                                </summary>
                                                <div class="system-update-step-body">
                                                    <div class="system-update-result" id="systemUpdateSafeCycleResult">
                                                        <div class="empty-state">
                                                            <span class="material-symbols-outlined">lock_clock</span>
                                                            <p>Analise um pacote para habilitar a preparação segura.</p>
                                                        </div>
                                                    </div>
                                                </div>
                                            </details>

                                            <details class="system-update-step">
                                                <summary>
                                                    <span class="system-update-step-number">5</span>
                                                    <div>
                                                        <strong>Atualização Modular</strong>
                                                        <small>Atualize módulos seletivamente com backup automático e rollback.</small>
                                                    </div>
                                                </summary>
                                                <div class="system-update-step-body">
                                                    <div class="system-update-official-actions">
                                                        <div>
                                                            <strong>Sistema de Atualização Modular</strong>
                                                            <p>Detecte mudanças, selecione módulos, aplique atualizações e faça rollback quando necessário.</p>
                                                        </div>
                                                        <button type="button" class="btn-add-type" onclick="window.location.href='system_modular_update.php'">
                                                            <span class="material-symbols-outlined">build_circle</span>
                                                            Abrir atualização modular
                                                        </button>
                                                    </div>
                                                </div>
                                            </details>
                                        </div>
                                    </section>
                                </div>
                            </details>
                        </div>
                    </div>
                </div>


<!-- ── Estilos: comparação de dumps ── -->
<style>
/* Upload row */
.dbc-upload-row {
    display: flex; align-items: stretch; gap: 0; margin-bottom: 16px;
}
.dbc-upload-card {
    flex: 1; border: 2px dashed #e2e8f0; border-radius: 12px; padding: 16px;
    display: flex; flex-direction: column; gap: 12px; background: #fff;
    transition: border-color .2s;
}
.dbc-upload-card.has-file { border-style: solid; }
.dbc-dev.has-file  { border-color: var(--custom-primary,#3b82f6); background: var(--custom-primary-soft,#eff6ff); }
.dbc-prod.has-file { border-color: #10b981; background: #f0fdf4; }
.dbc-upload-label { display: flex; align-items: center; gap: 10px; }
.dbc-upload-label .material-symbols-outlined { font-size: 26px; color: #94a3b8; }
.dbc-dev .dbc-upload-label .material-symbols-outlined  { color: var(--custom-primary,#3b82f6); }
.dbc-prod .dbc-upload-label .material-symbols-outlined { color: #10b981; }
.dbc-upload-label strong { display: block; font-size: 13px; font-weight: 700; color: #1a1a2e; }
.dbc-upload-label small  { font-size: 11px; color: #64748b; }
.dbc-file-btn {
    display: flex; align-items: center; gap: 7px; cursor: pointer;
    padding: 8px 14px; border-radius: 8px; border: 1.5px solid #e2e8f0;
    font-size: 12px; font-weight: 600; color: #374151; background: #f8fafc;
    transition: all .2s; white-space: nowrap; overflow: hidden;
}
.dbc-file-btn:hover { border-color: var(--custom-primary); color: var(--custom-primary); }
.dbc-file-btn.selected { border-color: var(--custom-primary); color: var(--custom-primary); background: #fff; }
.dbc-file-btn .material-symbols-outlined { font-size: 18px; flex-shrink: 0; }
.dbc-upload-arrow {
    display: flex; align-items: center; padding: 0 14px;
    color: #94a3b8; font-size: 0;
}
.dbc-upload-arrow .material-symbols-outlined { font-size: 28px; }
.dbc-actions { display: flex; justify-content: flex-end; margin-bottom: 4px; }

/* Resumo */
.dbc-summary {
    display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 16px;
}
@media(max-width:600px) { .dbc-summary { grid-template-columns: repeat(2,1fr); } }
.dbc-sum-card {
    padding: 12px 14px; border-radius: 10px; border: 1.5px solid #e2e8f0;
    display: flex; align-items: center; gap: 10px; background: #fff;
}
.dbc-sum-card .material-symbols-outlined { font-size: 24px; }
.dbc-sum-card strong { display: block; font-size: 20px; font-weight: 800; line-height: 1; }
.dbc-sum-card span   { font-size: 11px; color: #64748b; }
.dbc-sc-total    { } .dbc-sc-total .material-symbols-outlined    { color: #94a3b8; }
.dbc-sc-diff     { border-color: #fed7aa; } .dbc-sc-diff .material-symbols-outlined     { color: #f59e0b; }
.dbc-sc-new      { border-color: #a7f3d0; } .dbc-sc-new .material-symbols-outlined      { color: #10b981; }
.dbc-sc-ok       { border-color: #bbf7d0; } .dbc-sc-ok .material-symbols-outlined       { color: #22c55e; }

/* Idêntico */
.dbc-identical {
    display: flex; align-items: center; gap: 14px;
    padding: 18px 20px; border-radius: 12px; background: #f0fdf4;
    border: 1.5px solid #86efac; margin-bottom: 16px;
}
.dbc-identical .material-symbols-outlined { font-size: 32px; color: #22c55e; flex-shrink: 0; }
.dbc-identical strong { display: block; font-size: 15px; font-weight: 700; color: #14532d; }
.dbc-identical p { margin: 4px 0 0; font-size: 13px; color: #166534; }

/* Barra de migração */
.dbc-migration-bar {
    display: flex; align-items: center; justify-content: space-between; gap: 14px;
    padding: 14px 18px; border-radius: 12px; background: #fff;
    border: 1.5px solid var(--custom-primary); margin-bottom: 16px;
    box-shadow: 0 2px 8px rgba(16,185,129,.12);
}
.dbc-migration-info { display: flex; align-items: center; gap: 12px; }
.dbc-migration-info .material-symbols-outlined { font-size: 26px; color: var(--custom-primary); }
.dbc-migration-info strong { display: block; font-size: 14px; font-weight: 700; }
.dbc-migration-info small  { font-size: 12px; color: #64748b; }

/* Cards de diferença por tabela */
.dbc-diff-card {
    border: 1.5px solid #fde68a; border-radius: 10px; margin-bottom: 10px;
    overflow: hidden; background: #fff;
}
.dbc-diff-card-head {
    display: flex; align-items: center; gap: 10px;
    padding: 10px 14px; background: #fffbeb; border-bottom: 1px solid #fde68a;
    cursor: pointer;
}
.dbc-diff-card-head .material-symbols-outlined { font-size: 18px; color: #f59e0b; }
.dbc-diff-card-head strong { flex: 1; font-size: 13px; font-weight: 700; font-family: monospace; color: #1a1a2e; }
.dbc-diff-badges { display: flex; gap: 5px; }
.dbc-diff-badge { padding: 2px 8px; border-radius: 20px; font-size: 10px; font-weight: 700; }
.dbc-badge-new      { background: #d1fae5; color: #065f46; }
.dbc-badge-modified { background: #fef3c7; color: #92400e; }
.dbc-badge-missing  { background: #fee2e2; color: #991b1b; }
.dbc-diff-toggle .material-symbols-outlined { font-size: 18px; color: #94a3b8; transition: transform .2s; }
.dbc-diff-toggle.open .material-symbols-outlined { transform: rotate(180deg); }

.dbc-diff-body { display: none; padding: 12px 14px; }
.dbc-diff-body.open { display: block; }
.dbc-col-row {
    display: flex; align-items: flex-start; gap: 8px;
    padding: 6px 0; border-bottom: 1px solid #f1f5f9; font-size: 11px;
}
.dbc-col-row:last-child { border-bottom: none; }
.dbc-col-status { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; margin-top: 3px; }
.dbc-col-status-new      { background: #10b981; }
.dbc-col-status-modified { background: #f59e0b; }
.dbc-col-status-missing  { background: #ef4444; }
.dbc-col-name { font-family: monospace; font-weight: 700; color: #374151; min-width: 140px; }
.dbc-col-def  { color: #64748b; flex: 1; }
.dbc-col-sub  { display: block; font-size: 10px; color: #94a3b8; margin-top: 2px; }

/* Tabelas novas */
.dbc-new-table-card {
    border: 1.5px solid #a7f3d0; border-radius: 10px; margin-bottom: 10px;
    padding: 12px 14px; background: #f0fdf4; display: flex; align-items: center; gap: 10px;
}
.dbc-new-table-card .material-symbols-outlined { font-size: 20px; color: #10b981; }
.dbc-new-table-card strong { font-family: monospace; font-size: 13px; color: #065f46; }
.dbc-new-table-card small  { font-size: 11px; color: #166534; }

/* Tabelas idênticas (collapse) */
.dbc-identical-tables { margin-top: 12px; }
.dbc-identical-tables > summary {
    display: flex; align-items: center; gap: 8px; cursor: pointer;
    padding: 8px 12px; border-radius: 8px; background: #f8fafc;
    font-size: 12px; font-weight: 600; color: #64748b;
    border: 1px solid #e2e8f0; list-style: none;
}
.dbc-identical-tables > summary .material-symbols-outlined { font-size: 16px; color: #22c55e; }
.dbc-identical-list {
    display: flex; flex-wrap: wrap; gap: 6px; padding: 10px 12px;
}
.dbc-identical-chip {
    padding: 3px 10px; border-radius: 20px; background: #dcfce7;
    color: #166534; font-size: 11px; font-family: monospace; font-weight: 600;
}
</style>

<!-- ── Estilos do painel inline de exportação por módulo ── -->
<style>
.sua-module-export-row { border-left-color: var(--custom-primary) !important; }
.sua-badge-highlight { background: var(--custom-gradient) !important; box-shadow: 0 2px 8px rgba(16,185,129,.35); }

.sua-module-export-panel {
    margin: 0 0 12px;
    border: 1.5px solid #e2e8f0;
    border-radius: 12px;
    overflow: hidden;
    background: #f8fafc;
}

/* toolbar */
.sua-mep-toolbar {
    display: flex; align-items: center; gap: 16px; flex-wrap: wrap;
    padding: 12px 16px; background: #fff;
    border-bottom: 1px solid #e2e8f0; font-size: 12px;
}
.sua-mep-filters { display: flex; gap: 6px; }
.sua-mep-filter {
    padding: 4px 12px; border-radius: 20px; border: 1.5px solid #e2e8f0;
    background: #fff; font-size: 11px; font-weight: 600; cursor: pointer;
    color: #64748b; display: flex; align-items: center; gap: 5px; transition: all .2s;
}
.sua-mep-filter.active { background: var(--custom-gradient) !important; color: #fff !important; border-color: transparent; }
.sua-mep-file-filter { display: flex; align-items: center; gap: 8px; color: #64748b; }
.sua-mep-file-filter label { display: flex; align-items: center; gap: 4px; cursor: pointer; color: #374151; font-weight: 500; }
.sua-mep-file-filter input { accent-color: var(--custom-primary); }
.sua-mep-sel-actions { display: flex; align-items: center; gap: 6px; margin-left: auto; }
.sua-mep-link { background: none; border: none; color: var(--custom-primary); font-size: 11px; font-weight: 600; cursor: pointer; padding: 0; text-decoration: underline; }
.sua-dot { width: 7px; height: 7px; border-radius: 50%; display: inline-block; }
.sua-dot-new { background: #10b981; }

/* loading */
.sua-mep-loading { display: flex; align-items: center; justify-content: center; gap: 12px; padding: 32px; color: #64748b; font-size: 13px; }
.sua-mep-spinner { width: 20px; height: 20px; border: 2.5px solid #e2e8f0; border-top-color: var(--custom-primary); border-radius: 50%; animation: suaSpin .7s linear infinite; flex-shrink: 0; }
@keyframes suaSpin { to { transform: rotate(360deg); } }

/* grid */
.sua-mep-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    gap: 10px;
    padding: 12px;
}
.sua-mep-grid.filter-changed .sua-mep-card:not(.has-changes) { display: none; }

/* card */
.sua-mep-card {
    background: #fff; border: 2px solid #e2e8f0; border-radius: 10px;
    cursor: pointer; transition: border-color .2s, box-shadow .2s;
    overflow: hidden;
}
.sua-mep-card:hover { border-color: var(--custom-primary); box-shadow: 0 2px 10px rgba(0,0,0,.08); }
.sua-mep-card.selected { border-color: var(--custom-primary) !important; box-shadow: 0 0 0 3px rgba(16,185,129,.15); }
.sua-mep-card.has-changes { border-left: 3px solid var(--custom-primary); }

.sua-mep-card-head {
    display: flex; align-items: center; gap: 10px;
    padding: 10px 12px; border-bottom: 1px solid #f1f5f9;
}
.sua-mep-chk { width: 16px; height: 16px; accent-color: var(--custom-primary); cursor: pointer; flex-shrink: 0; }
.sua-mep-icon {
    width: 32px; height: 32px; border-radius: 8px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center;
    background: var(--custom-gradient);
}
.sua-mep-icon .material-symbols-outlined { font-size: 17px; color: #fff; }
.sua-mep-meta { flex: 1; min-width: 0; }
.sua-mep-meta strong { display: block; font-size: 12px; font-weight: 700; color: #1a1a2e; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sua-mep-meta span { font-size: 10px; color: #94a3b8; }
.sua-mep-sens { padding: 2px 7px; border-radius: 20px; font-size: 9px; font-weight: 700; text-transform: uppercase; }
.sua-mep-sens-critical { background: #fee2e2; color: #dc2626; }
.sua-mep-sens-high     { background: #ffedd5; color: #ea580c; }
.sua-mep-sens-medium   { background: #fef9c3; color: #b45309; }
.sua-mep-sens-low      { background: #dcfce7; color: #16a34a; }

.sua-mep-badges { display: flex; gap: 5px; padding: 7px 12px; flex-wrap: wrap; }
.sua-mep-badge { display: inline-flex; align-items: center; gap: 3px; padding: 2px 8px; border-radius: 20px; font-size: 10px; font-weight: 700; }
.sua-mep-badge-new      { background: #d1fae5; color: #065f46; }
.sua-mep-badge-modified { background: #fef3c7; color: #92400e; }
.sua-mep-badge-unchanged{ background: #f1f5f9; color: #64748b; }
.sua-mep-no-changes { font-size: 11px; color: #94a3b8; padding: 7px 12px; font-style: italic; }

/* toggle arquivos */
.sua-mep-toggle {
    display: flex; align-items: center; gap: 5px;
    padding: 6px 12px; font-size: 11px; font-weight: 600; color: var(--custom-primary);
    cursor: pointer; border: none; background: none; width: 100%;
    border-top: 1px solid #f1f5f9; transition: background .15s;
}
.sua-mep-toggle:hover { background: #f8fafc; }
.sua-mep-toggle .material-symbols-outlined { font-size: 15px; transition: transform .2s; }
.sua-mep-toggle.open .material-symbols-outlined { transform: rotate(180deg); }
.sua-mep-files { display: none; max-height: 200px; overflow-y: auto; background: #f8fafc; border-top: 1px solid #f1f5f9; }
.sua-mep-files.open { display: block; }
.sua-mep-file { display: flex; align-items: center; gap: 7px; padding: 5px 12px; font-size: 10px; font-family: monospace; border-bottom: 1px solid #f1f5f9; color: #374151; }
.sua-mep-file:last-child { border-bottom: none; }
.sua-mep-fstatus { width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; }
.sua-mep-fstatus-new      { background: #10b981; }
.sua-mep-fstatus-modified { background: #f59e0b; }
.sua-mep-fstatus-unchanged{ background: #cbd5e1; }
.sua-mep-fpath { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sua-mep-fsize { color: #94a3b8; flex-shrink: 0; }

/* footer */
.sua-mep-footer {
    display: flex; align-items: center; justify-content: space-between;
    padding: 10px 16px; background: #fff; border-top: 1.5px solid var(--custom-primary);
    font-size: 13px; color: #374151; font-weight: 600; gap: 12px;
}
</style>


<!-- ── JS: comparador de dumps SQL ── -->
<script>
(function () {
'use strict';

var migrationFile = null;

function setupFileInput(inputId, nameId, cardClass) {
    var input = document.getElementById(inputId);
    var nameEl = document.getElementById(nameId);
    if (!input) return;
    input.addEventListener('change', function () {
        if (input.files && input.files[0]) {
            nameEl.textContent = input.files[0].name;
            input.parentElement.classList.add('selected');
            var card = input.closest('.dbc-upload-card');
            if (card) card.classList.add('has-file');
        }
    });
}
setupFileInput('dbcDevFile',  'dbcDevName');
setupFileInput('dbcProdFile', 'dbcProdName');

var form = document.getElementById('dbDumpCompareForm');
if (form) {
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var devFile  = document.getElementById('dbcDevFile').files[0];
        var prodFile = document.getElementById('dbcProdFile').files[0];
        if (!devFile || !prodFile) { showToast('Selecione os dois arquivos .sql', 'error'); return; }

        var btn = document.getElementById('dbcCompareBtn');
        btn.disabled = true;
        btn.innerHTML = '<span style="width:14px;height:14px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;display:inline-block;vertical-align:middle;animation:suaSpin .7s linear infinite;margin-right:6px"></span>Analisando...';

        fetch('includes/api/admin/database_dump_compare.php', {
            method: 'POST', credentials: 'same-origin', body: new FormData(form)
        })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            btn.disabled = false;
            btn.innerHTML = '<span class="material-symbols-outlined">manage_search</span>Analisar diferenças';
            if (!d.success) { showToast(d.error || 'Erro na análise', 'error'); return; }
            renderDumpResult(d);
        })
        .catch(function (e) {
            btn.disabled = false;
            btn.innerHTML = '<span class="material-symbols-outlined">manage_search</span>Analisar diferenças';
            showToast('Erro: ' + e.message, 'error');
        });
    });
}

function renderDumpResult(d) {
    var res = document.getElementById('dbcResult');
    res.style.display = 'block';
    var s = d.summary;
    document.getElementById('dbcSummary').innerHTML =
        dbcSumCard('table_chart', s.total,       'tabelas total',    'dbc-sc-total') +
        dbcSumCard('difference',  s.with_diffs,  'com diferenças',   'dbc-sc-diff')  +
        dbcSumCard('add_circle',  s.new_tables,  'tabelas novas',    'dbc-sc-new')   +
        dbcSumCard('check_circle',s.identical,   'idênticas',        'dbc-sc-ok');

    document.getElementById('dbcIdentical').style.display = d.is_identical ? 'flex' : 'none';

    var bar = document.getElementById('dbcMigrationBar');
    if (d.migration_file) {
        migrationFile = d.migration_file;
        bar.style.display = 'flex';
        document.getElementById('dbcMigrationSize').textContent = 'Pronto para o phpMyAdmin — ' + dbcFmt(d.migration_size);
        document.getElementById('dbcDownloadBtn').onclick = async function () {
            try {
                const resp = await fetch('includes/api/admin/database_dump_compare.php?action=download&file=' + encodeURIComponent(migrationFile), {
                    headers: { 'X-CSRF-Token': window.CSRF_TOKEN || '' }
                });
                if (!resp.ok) { showToast('Erro ao baixar o SQL.', 'error'); return; }
                const blob = await resp.blob();
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url; a.download = migrationFile; a.click();
                URL.revokeObjectURL(url);
            } catch (e) { showToast('Erro ao baixar o SQL.', 'error'); }
        };
    } else {
        bar.style.display = 'none';
    }

    var diffList = document.getElementById('dbcDiffList');
    diffList.innerHTML = '';
    var diffs = d.table_diffs || {};
    Object.keys(diffs).forEach(function (tname) { diffList.appendChild(buildDiffCard(tname, diffs[tname])); });

    var newList = document.getElementById('dbcNewTables');
    newList.innerHTML = '';
    (d.new_tables || []).forEach(function (t) {
        newList.innerHTML += '<div class="dbc-new-table-card"><span class="material-symbols-outlined">add_circle</span><div><strong>' + dbcEsc(t) + '</strong><small>Tabela nova no DEV — o CREATE TABLE está incluído no script de migração.</small></div></div>';
    });

    var identDet  = document.getElementById('dbcIdenticalDetails');
    var identList = document.getElementById('dbcIdenticalList');
    if (d.identical && d.identical.length) {
        identDet.style.display = '';
        document.getElementById('dbcIdenticalCount').textContent = d.identical.length;
        identList.innerHTML = d.identical.map(function (t) { return '<span class="dbc-identical-chip">' + dbcEsc(t) + '</span>'; }).join('');
    } else { identDet.style.display = 'none'; }

    res.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function dbcSumCard(icon, val, label, cls) {
    return '<div class="dbc-sum-card ' + cls + '"><span class="material-symbols-outlined">' + icon + '</span><div><strong>' + val + '</strong><span>' + label + '</span></div></div>';
}

function buildDiffCard(tname, diff) {
    var card = document.createElement('div');
    card.className = 'dbc-diff-card';
    var newC  = Object.keys(diff.new_cols || {}).length;
    var modC  = Object.keys(diff.changed_cols || {}).length;
    var misC  = Object.keys(diff.missing_cols || {}).length;
    var badges = '';
    if (newC)  badges += '<span class="dbc-diff-badge dbc-badge-new">'      + newC  + ' nova(s)</span>';
    if (modC)  badges += '<span class="dbc-diff-badge dbc-badge-modified">'  + modC  + ' modificada(s)</span>';
    if (misC)  badges += '<span class="dbc-diff-badge dbc-badge-missing">'   + misC  + ' só na prod</span>';
    var head = document.createElement('div');
    head.className = 'dbc-diff-card-head';
    head.innerHTML = '<span class="material-symbols-outlined">table_rows</span><strong>' + dbcEsc(tname) + '</strong><div class="dbc-diff-badges">' + badges + '</div><span class="dbc-diff-toggle"><span class="material-symbols-outlined">expand_more</span></span>';
    var body = document.createElement('div');
    body.className = 'dbc-diff-body';
    Object.keys(diff.new_cols || {}).forEach(function (col) {
        body.appendChild(buildColRow('new', col, diff.new_cols[col], 'Nova coluna — adicionar na produção'));
    });
    Object.keys(diff.changed_cols || {}).forEach(function (col) {
        var v = diff.changed_cols[col];
        body.appendChild(buildColRow('modified', col, v.dev, 'DEV: ' + v.dev + ' | PROD: ' + v.prod));
    });
    Object.keys(diff.missing_cols || {}).forEach(function (col) {
        body.appendChild(buildColRow('missing', col, diff.missing_cols[col], 'Existe na produção mas não no DEV'));
    });
    head.addEventListener('click', function () {
        head.querySelector('.dbc-diff-toggle').classList.toggle('open');
        body.classList.toggle('open');
    });
    card.appendChild(head); card.appendChild(body);
    return card;
}

function buildColRow(status, col, def, hint) {
    var row = document.createElement('div');
    row.className = 'dbc-col-row';
    row.innerHTML = '<span class="dbc-col-status dbc-col-status-' + status + '"></span><span class="dbc-col-name">' + dbcEsc(col) + '</span><span class="dbc-col-def">' + dbcEsc(def) + '<span class="dbc-col-sub">' + dbcEsc(hint) + '</span></span>';
    return row;
}

function dbcEsc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
function dbcFmt(b) { if(!b)return''; if(b<1024)return b+'B'; if(b<1048576)return(b/1024).toFixed(1)+'KB'; return(b/1048576).toFixed(1)+'MB'; }

})();
</script>

<!-- ── JS do painel inline ── -->
<script>
(function () {
'use strict';

var suaData = [];

document.getElementById('btnOpenModuleExport').addEventListener('click', function () {
    var panel = document.getElementById('suaModuleExportPanel');
    var isOpen = panel.style.display !== 'none';
    panel.style.display = isOpen ? 'none' : 'block';
    if (!isOpen && suaData.length === 0) suaLoadStatus();
});

function suaLoadStatus() {
    document.getElementById('suaMepLoading').style.display = 'flex';
    document.getElementById('suaMepGrid').style.display    = 'none';
    document.getElementById('suaMepFooter').style.display  = 'none';
    document.getElementById('suaMepGrid').innerHTML        = '';

    fetch('includes/api/admin/module_export.php?action=status', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            document.getElementById('suaMepLoading').style.display = 'none';
            if (!d.success) { showToast(d.error || 'Erro ao carregar', 'error'); return; }
            suaData = d.modules;
            suaRenderGrid(d.modules);
            document.getElementById('suaMepGrid').style.display = 'grid';
        })
        .catch(function (e) {
            document.getElementById('suaMepLoading').style.display = 'none';
            showToast('Erro: ' + e.message, 'error');
        });
}

function suaRenderGrid(modules) {
    var grid = document.getElementById('suaMepGrid');
    grid.innerHTML = '';
    modules.forEach(function (m) { grid.appendChild(suaBuildCard(m)); });
    suaUpdateFooter();
}

function suaBuildCard(m) {
    var card = document.createElement('div');
    card.className = 'sua-mep-card' + (m.has_changes ? ' has-changes' : '');
    card.dataset.key = m.key;

    var sensMap = { critical: 'sua-mep-sens-critical', high: 'sua-mep-sens-high', medium: 'sua-mep-sens-medium', low: 'sua-mep-sens-low' };
    var sens = '<span class="sua-mep-sens ' + (sensMap[m.sensitivity] || 'sua-mep-sens-low') + '">' + m.sensitivity + '</span>';

    var badges = '';
    if (m.new       > 0) badges += '<span class="sua-mep-badge sua-mep-badge-new"><span class="sua-dot sua-dot-new"></span>' + m.new + ' novos</span>';
    if (m.modified  > 0) badges += '<span class="sua-mep-badge sua-mep-badge-modified"><span class="sua-dot" style="background:#f59e0b"></span>' + m.modified + ' modif.</span>';
    if (m.unchanged > 0) badges += '<span class="sua-mep-badge sua-mep-badge-unchanged">' + m.unchanged + ' ok</span>';

    var fileItems = m.files.map(function (f) {
        return '<div class="sua-mep-file">' +
            '<span class="sua-mep-fstatus sua-mep-fstatus-' + f.status + '"></span>' +
            '<span class="sua-mep-fpath" title="' + suaEsc(f.path) + '">' + suaEsc(f.path) + '</span>' +
            '<span class="sua-mep-fsize">' + suaFmt(f.size) + '</span>' +
            '</div>';
    }).join('');

    card.innerHTML =
        '<div class="sua-mep-card-head">' +
        '  <input type="checkbox" class="sua-mep-chk" data-key="' + m.key + '">' +
        '  <div class="sua-mep-icon"><span class="material-symbols-outlined">' + suaEsc(m.icon) + '</span></div>' +
        '  <div class="sua-mep-meta"><strong>' + suaEsc(m.label) + '</strong><span>' + suaEsc(m.description) + '</span></div>' +
        '  ' + sens +
        '</div>' +
        '<div class="sua-mep-badges">' + (badges || '<span class="sua-mep-no-changes">Sem arquivos mapeados</span>') + '</div>' +
        '<button class="sua-mep-toggle" type="button"><span class="material-symbols-outlined">expand_more</span>Arquivos (' + m.total + ')</button>' +
        '<div class="sua-mep-files">' + fileItems + '</div>';

    var toggle = card.querySelector('.sua-mep-toggle');
    var list   = card.querySelector('.sua-mep-files');
    toggle.addEventListener('click', function (e) { e.stopPropagation(); toggle.classList.toggle('open'); list.classList.toggle('open'); });

    var chk = card.querySelector('.sua-mep-chk');
    chk.addEventListener('change', function () { card.classList.toggle('selected', chk.checked); suaUpdateFooter(); });
    card.addEventListener('click', function (e) {
        if (e.target === chk || toggle.contains(e.target)) return;
        chk.checked = !chk.checked;
        card.classList.toggle('selected', chk.checked);
        suaUpdateFooter();
    });
    return card;
}

function suaGetSelected() {
    var keys = [];
    document.querySelectorAll('.sua-mep-chk:checked').forEach(function (c) { keys.push(c.dataset.key); });
    return keys;
}

function suaUpdateFooter() {
    var keys   = suaGetSelected();
    var footer = document.getElementById('suaMepFooter');
    footer.style.display = keys.length ? 'flex' : 'none';
    if (keys.length) {
        var names = keys.map(function (k) { var m = suaData.find(function (x) { return x.key === k; }); return m ? m.label : k; });
        document.getElementById('suaMepFooterText').textContent = keys.length + ' módulo(s): ' + names.join(', ');
    }
}

// Filtros visuais
document.querySelectorAll('[data-mep-filter]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.querySelectorAll('[data-mep-filter]').forEach(function (b) { b.classList.remove('active'); });
        btn.classList.add('active');
        var grid = document.getElementById('suaMepGrid');
        if (btn.dataset.mepFilter === 'changed') grid.classList.add('filter-changed');
        else grid.classList.remove('filter-changed');
    });
});

document.getElementById('suaMepSelectAll').addEventListener('click', function () {
    document.querySelectorAll('.sua-mep-chk').forEach(function (c) { c.checked = true; c.closest('.sua-mep-card').classList.add('selected'); });
    suaUpdateFooter();
});
document.getElementById('suaMepSelectChanged').addEventListener('click', function () {
    document.querySelectorAll('.sua-mep-card').forEach(function (card) {
        var chk = card.querySelector('.sua-mep-chk');
        var state = card.classList.contains('has-changes');
        chk.checked = state; card.classList.toggle('selected', state);
    });
    suaUpdateFooter();
});
document.getElementById('suaMepClear').addEventListener('click', function () {
    document.querySelectorAll('.sua-mep-chk').forEach(function (c) { c.checked = false; c.closest('.sua-mep-card').classList.remove('selected'); });
    suaUpdateFooter();
});

// Exportar
document.getElementById('suaMepExportBtn').addEventListener('click', function () {
    var keys = suaGetSelected();
    if (!keys.length) { showToast('Selecione ao menos um módulo', 'error'); return; }

    var ff = document.querySelector('input[name="suaMepFileFilter"]:checked');
    var fileFilter = ff ? ff.value : 'all';

    var btn = document.getElementById('suaMepExportBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="sua-mep-spinner" style="width:14px;height:14px;border-width:2px;display:inline-block;vertical-align:middle;margin-right:6px"></span>Gerando...';

    fetch('includes/api/admin/module_export.php?action=export', {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ modules: keys, filter: fileFilter, csrf_token: window.CSRF_TOKEN || '' })
    })
    .then(function (r) { return r.json(); })
    .then(function (d) {
        btn.disabled = false;
        btn.innerHTML = '<span class="material-symbols-outlined">download</span>Baixar ZIP';
        if (!d.success) { showToast(d.error || 'Erro ao gerar ZIP', 'error'); return; }
        showToast('ZIP gerado (' + suaFmt(d.size) + '). Download iniciando...', 'success');
        var a = document.createElement('a');
        a.href = d.download; a.download = d.filename;
        document.body.appendChild(a); a.click();
        setTimeout(function () { document.body.removeChild(a); }, 200);
    })
    .catch(function (e) {
        btn.disabled = false;
        btn.innerHTML = '<span class="material-symbols-outlined">download</span>Baixar ZIP';
        showToast('Erro: ' + e.message, 'error');
    });
});

function suaEsc(s) {
    return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function suaFmt(b) {
    if (!b) return '—';
    if (b < 1024) return b + 'B';
    if (b < 1048576) return (b/1024).toFixed(1) + 'KB';
    return (b/1048576).toFixed(1) + 'MB';
}

// ── Badge de integridade do registry ─────────────────────────────────
fetch('includes/api/admin/registry_audit.php?action=status')
    .then(r => r.json())
    .then(d => {
        if (d.ok && d.issues > 0) {
            const badge = document.getElementById('regAuditBadge');
            if (badge) {
                badge.textContent = d.issues + ' pendente(s)';
                badge.style.display = 'inline-block';
            }
        }
    }).catch(() => {});

})();
</script>
