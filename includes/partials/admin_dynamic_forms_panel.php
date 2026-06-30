                <!-- ABA FORMULÁRIOS DINÂMICOS -->
                <div id="formulariosDinamicos" class="content-section">
                    <div class="dynamic-forms-panel">
                        <div class="dynamic-forms-header">
                            <div>
                                <h2>Formulários Dinâmicos</h2>
                                <p>Configure formulários por tipo e um ou mais motivos de chamado, com campos condicionais e máscaras.</p>
                            </div>
                        </div>

                        <div class="dynamic-forms-accordion-list">
                            <details class="dynamic-forms-accordion">
                                <summary>
                                    <span class="material-symbols-outlined">rule</span>
                                    <div>
                                        <strong>Configuração de uso</strong>
                                        <small>Ativação controlada dos formulários dinâmicos na abertura de chamado.</small>
                                    </div>
                                </summary>
                                <div class="dynamic-forms-accordion-body">
                                    <label class="dynamic-forms-settings-card">
                                        <span class="material-symbols-outlined">rule</span>
                                        <div>
                                            <strong>Integração na abertura de chamado</strong>
                                            <p>Quando ativa, a etapa 3 carrega campos dinâmicos vinculados ao tipo e aos motivos selecionados e grava as respostas junto ao chamado.</p>
                                        </div>
                                        <input type="checkbox" id="dynamicFormsOpenTicketEnabled">
                                    </label>
                                    <label class="dynamic-forms-settings-card">
                                        <span class="material-symbols-outlined">sync_alt</span>
                                        <div>
                                            <strong>Exibir migração de chamados antigos</strong>
                                            <p>Mantenha ativo somente durante a conversão dos chamados anteriores. Depois da homologação, desative para ocultar e bloquear a rotina de migração.</p>
                                        </div>
                                        <input type="checkbox" id="dynamicFormsMigrationEnabled">
                                    </label>
                                </div>
                            </details>

                            <details class="dynamic-forms-accordion">
                                <summary>
                                    <span class="material-symbols-outlined">dynamic_form</span>
                                    <div>
                                        <strong>Formulários</strong>
                                        <small>Cadastro, edição, campos, ordenação e modelos padrão por tipo de solicitação.</small>
                                    </div>
                                </summary>
                                <div class="dynamic-forms-accordion-body">
                                    <div class="dynamic-forms-standard-card">
                                        <div>
                                            <strong>Cadastro de formulários</strong>
                                            <p>Carregue os modelos existentes ou inicie um novo formulário vinculado a tipo e múltiplos motivos.</p>
                                        </div>
                                        <div class="dynamic-form-actions">
                                            <button type="button" class="btn-secondary" id="btnReloadDynamicForms">
                                                <span class="material-symbols-outlined">refresh</span>
                                                Atualizar
                                            </button>
                                            <button type="button" class="btn-add-type" id="btnNewDynamicForm">
                                                <span class="material-symbols-outlined">add</span>
                                                Novo formulário
                                            </button>
                                        </div>
                                    </div>

                                    <div class="dynamic-forms-standard-card">
                                        <div>
                                            <strong>Modelos padrão dos tipos atuais</strong>
                                            <p>Gera formulários inativos para os tipos de solicitação existentes, preservando o fluxo atual até revisão e ativação manual.</p>
                                        </div>
                                        <button type="button" class="btn-secondary" id="btnGenerateStandardDynamicForms">
                                            <span class="material-symbols-outlined">auto_fix_high</span>
                                            Gerar modelos padrão
                                        </button>
                                    </div>

                                    <div class="dynamic-standard-result" id="dynamicStandardResult">
                                        <span class="material-symbols-outlined">info</span>
                                        <p>Os modelos serão criados apenas para tipos que ainda não possuem formulário vinculado.</p>
                                    </div>

                                    <div class="dynamic-forms-layout">
                                        <section class="dynamic-forms-list-card">
                                <div class="dynamic-forms-list-head">
                                    <div>
                                        <h3>Formulários</h3>
                                        <p>Selecione um formulário para editar seus campos.</p>
                                    </div>
                                </div>
                                <div class="dynamic-forms-list" id="dynamicFormsList">
                                    <div class="empty-state">
                                        <span class="material-symbols-outlined">dynamic_form</span>
                                        <p>Clique em Atualizar para carregar.</p>
                                    </div>
                                </div>
                                        </section>

                                        <section class="dynamic-form-editor-card">
                                <form class="dynamic-form-editor" id="dynamicFormEditor">
                                    <input type="hidden" id="dynamicFormId">
                                    <div class="dynamic-form-grid">
                                        <label>Nome
                                            <input type="text" id="dynamicFormName" required>
                                        </label>
                                        <label>Status
                                            <select id="dynamicFormActive">
                                                <option value="1">Ativo</option>
                                                <option value="0">Inativo</option>
                                            </select>
                                        </label>
                                        <label>Exibir Assunto
                                            <select id="dynamicFormShowSubject">
                                                <option value="1">Sim</option>
                                                <option value="0">Não</option>
                                            </select>
                                        </label>
                                        <label>Exibir Descrição Detalhada
                                            <select id="dynamicFormShowDescription">
                                                <option value="1">Sim</option>
                                                <option value="0">Não</option>
                                            </select>
                                        </label>
                                        <label>Exibir Anexo
                                            <select id="dynamicFormShowAttachment">
                                                <option value="1">Sim</option>
                                                <option value="0">Não</option>
                                            </select>
                                        </label>
                                        <label>Tipo de chamado
                                            <select id="dynamicFormType"></select>
                                        </label>
                                        <label class="dynamic-form-description">Descrição
                                            <textarea id="dynamicFormDescription" rows="3"></textarea>
                                        </label>
                                        <label class="dynamic-form-motives">Motivos
                                            <select id="dynamicFormMotive" multiple size="7"></select>
                                            <small class="help">Selecione um ou mais motivos. Sem seleção, o formulário vale para todo o tipo.</small>
                                        </label>
                                    </div>
                                    <div class="dynamic-form-actions">
                                        <button type="button" class="btn-danger" id="btnDeleteDynamicForm">
                                            <span class="material-symbols-outlined">delete</span>
                                            Excluir
                                        </button>
                                        <button type="submit" class="btn-add-type">
                                            <span class="material-symbols-outlined">save</span>
                                            Salvar formulário
                                        </button>
                                    </div>
                                </form>

                                <div class="dynamic-fields-section">
                                    <div class="dynamic-fields-header">
                                        <div>
                                            <h3>Campos</h3>
                                            <p>Monte a estrutura do formulário com ordenação, obrigatoriedade, máscara e condição.</p>
                                        </div>
                                        <button type="button" class="btn-secondary" id="btnNewDynamicField">
                                            <span class="material-symbols-outlined">add</span>
                                            Novo campo
                                        </button>
                                    </div>

                                    <div class="dynamic-fields-list" id="dynamicFieldsList"></div>

                                    <form class="dynamic-field-editor" id="dynamicFieldEditor" style="display:none;">
                                        <input type="hidden" id="dynamicFieldId">
                                        <div class="dynamic-field-editor-head">
                                            <div>
                                                <h4>Configuração do campo</h4>
                                                <p>Defina como o campo aparece na abertura do chamado, suas validações e dependências.</p>
                                            </div>
                                            <span class="dynamic-field-editor-badge">Campos obrigatórios marcados com *</span>
                                        </div>
                                        <div class="dynamic-form-grid">
                                            <label>Rótulo
                                                <input type="text" id="dynamicFieldLabel" required>
                                                <small>Nome exibido para o usuário.</small>
                                            </label>
                                            <label>Chave
                                                <input type="text" id="dynamicFieldKey" required>
                                                <small>Identificador interno. Ex.: cpf, telefone, setor.</small>
                                            </label>
                                            <label>Tipo
                                                <select id="dynamicFieldType"></select>
                                                <small id="dynamicFieldTypeHint">Escolha o tipo de dado que será preenchido.</small>
                                            </label>
                                            <label>Ordem
                                                <input type="number" id="dynamicFieldOrder" min="1" value="1">
                                                <small>Define a posição do campo no formulário.</small>
                                            </label>
                                            <label>Largura no formulário
                                                <select id="dynamicFieldWidth">
                                                    <option value="half">Metade da linha</option>
                                                    <option value="full">Linha inteira</option>
                                                    <option value="third">Um terço da linha</option>
                                                </select>
                                                <small>Controla se o campo fica lado a lado ou ocupa mais espaço.</small>
                                            </label>
                                            <label>Obrigatório
                                                <select id="dynamicFieldRequired">
                                                    <option value="0">Não</option>
                                                    <option value="1">Sim</option>
                                                </select>
                                            </label>
                                            <label>Status
                                                <select id="dynamicFieldActive">
                                                    <option value="1">Ativo</option>
                                                    <option value="0">Inativo</option>
                                                </select>
                                            </label>
                                            <label>Modelo de máscara
                                                <select id="dynamicFieldMaskPreset">
                                                    <option value="">Sem modelo</option>
                                                    <option value="000.000.000-00">CPF</option>
                                                    <option value="(00) 00000-0000">Telefone celular</option>
                                                    <option value="(00) 0000-0000">Telefone fixo</option>
                                                    <option value="000000">Matrícula</option>
                                                    <option value="00000000">MASP</option>
                                                    <option value="00/0000">Mês/Ano</option>
                                                    <option value="00/00/0000">Data</option>
                                                </select>
                                            </label>
                                            <label>Máscara
                                                <input type="text" id="dynamicFieldMask" placeholder="Ex.: 000.000.000-00">
                                                <small>Use 0 para números. Ex.: (00) 00000-0000.</small>
                                            </label>
                                            <label class="dynamic-condition-field">Campo condicional
                                                <select id="dynamicFieldShowIf"></select>
                                                <small>Mostre este campo apenas quando outro campo tiver um valor específico.</small>
                                            </label>
                                            <label class="dynamic-condition-field">Valor condicional
                                                <input type="text" id="dynamicFieldShowValue">
                                                <small>Ex.: Sim, Rede, SEI.</small>
                                            </label>
                                            <label class="dynamic-form-full">Placeholder
                                                <input type="text" id="dynamicFieldPlaceholder">
                                            </label>
                                            <label class="dynamic-form-full">Texto de ajuda
                                                <input type="text" id="dynamicFieldHelp">
                                            </label>
                                            <label class="dynamic-form-full" id="dynamicFieldOptionsBlock">Opções
                                                <textarea id="dynamicFieldOptions" rows="4" placeholder="Uma opção por linha. Use Texto|valor quando precisar."></textarea>
                                                <small>Usado em campos Select, Sim/Não e Multiacesso. Uma opção por linha.</small>
                                            </label>
                                        </div>
                                        <div class="dynamic-form-actions">
                                            <button type="button" class="btn-danger" id="btnDeleteDynamicField">
                                                <span class="material-symbols-outlined">delete</span>
                                                Excluir campo
                                            </button>
                                            <button type="button" class="btn-secondary" id="btnCancelDynamicField">
                                                Cancelar
                                            </button>
                                            <button type="submit" class="btn-add-type">
                                                <span class="material-symbols-outlined">save</span>
                                                Salvar campo
                                            </button>
                                        </div>
                                    </form>
                                </div>
                                        </section>
                                    </div>
                                </div>
                            </details>

                            <details class="dynamic-forms-accordion" id="dynamicFormsMigrationAccordion">
                                <summary>
                                    <span class="material-symbols-outlined">sync_alt</span>
                                    <div>
                                        <strong>Migração</strong>
                                        <small>Simulação e execução da migração de chamados anteriores para respostas dinâmicas.</small>
                                    </div>
                                </summary>
                                <div class="dynamic-forms-accordion-body">
                                    <section class="dynamic-forms-migration-card">
                                        <div class="dynamic-forms-migration-head">
                                            <div class="dynamic-forms-migration-title">
                                                <span class="material-symbols-outlined">sync_alt</span>
                                                <div>
                                                    <strong>Migração de chamados anteriores</strong>
                                                    <p>Use no formulário selecionado para mapear campos antigos do chamado e gravar as respostas dinâmicas sem duplicar registros.</p>
                                                </div>
                                            </div>
                                            <div class="dynamic-form-actions">
                                                <button type="button" class="btn-secondary" id="btnSimulateDynamicMigration">
                                                    <span class="material-symbols-outlined">fact_check</span>
                                                    Simular
                                                </button>
                                                <button type="button" class="btn-add-type" id="btnRunDynamicMigration">
                                                    <span class="material-symbols-outlined">play_arrow</span>
                                                    Executar migração
                                                </button>
                                            </div>
                                        </div>
                                        <div class="dynamic-migration-result" id="dynamicMigrationResult">
                                            <span class="material-symbols-outlined">info</span>
                                            <p>Selecione um formulário e clique em Simular para conferir chamados encontrados, campos mapeados e campos ignorados.</p>
                                        </div>
                                    </section>
                                </div>
                            </details>
                        </div>
                    </div>
                </div>
