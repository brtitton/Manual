<section class="automation-tab-panel" data-automation-panel="envio-lote" id="automation-panel-envio-lote" role="tabpanel" aria-labelledby="automation-tab-envio-lote" hidden>

    <!-- ACCORDION 1 — Contratos Importados -->
    <details class="automation-card automation-accordion" id="accordionContratosGrid">
        <summary class="automation-card-head">
            <span class="material-symbols-outlined">contact_mail</span>
            <div>
                <h3>Contratos Importados
                    <span class="ce-badge ce-badge--total" id="ceBadgeTotal" style="display:none"></span>
                </h3>
                <p>Importe a planilha .xlsx e envie e-mails em lote com anexo para os titulares.</p>
            </div>
            <button type="button" class="ce-info-btn" id="ceBtnAjudaContratos" title="Como funciona o processo" style="margin-left:auto;align-self:center">
                <span class="material-symbols-outlined">help</span>
            </button>
        </summary>
        <div class="automation-accordion-body">

            <!-- Toolbar (redesenhada 06/07/2026: filtros e ações agrupados em
                 menus para desafogar a barra) -->
            <div class="ce-toolbar">
                <div class="ce-toolbar-left">
                    <input type="text" id="ceBusca" class="ce-input-search" placeholder="Buscar nome, contrato, e-mail…">

                    <!-- Filtros agrupados num popover -->
                    <div class="ce-col-picker-wrap" id="ceFiltrosWrap">
                        <button type="button" class="btn-secondary" id="ceBtnFiltrosMenu" title="Filtrar registros">
                            <span class="material-symbols-outlined">filter_list</span>
                            Filtros<span id="ceFiltrosCount" class="ce-badge ce-badge--total" style="display:none"></span>
                            <span class="material-symbols-outlined" style="font-size:16px">expand_more</span>
                        </button>
                        <div class="ce-col-picker" id="ceFiltrosMenu" style="display:none;min-width:230px;padding:.75rem;left:0;right:auto">
                            <button type="button" class="btn-secondary btn-sm" id="ceBtnLimparFiltros" style="width:100%;justify-content:center;margin-bottom:.6rem">
                                <span class="material-symbols-outlined" style="font-size:15px">filter_alt_off</span>
                                Limpar filtros
                            </button>
                            <label class="ce-filtro-label">Status
                                <select id="ceFiltroStatus" class="ce-select" style="width:100%">
                                    <option value="">Todos os status</option>
                                    <option value="pendente">Pendente</option>
                                    <option value="enviado">Enviado</option>
                                    <option value="erro">Erro</option>
                                </select>
                            </label>
                            <label class="ce-filtro-label">Tipo de protocolo
                                <select id="ceFiltroTipoProtocolo" class="ce-select" style="width:100%">
                                    <option value="">Todos os protocolos</option>
                                    <option value="0015">Protocolo 0015</option>
                                    <option value="fiducial">Fiducial</option>
                                    <option value="outros">Outros</option>
                                </select>
                            </label>
                            <label class="ce-filtro-label">Boleto
                                <select id="ceFiltroBoleto" class="ce-select" style="width:100%">
                                    <option value="">Boleto (todos)</option>
                                    <option value="sim">Com boleto</option>
                                    <option value="nao">Sem boleto</option>
                                </select>
                            </label>
                            <label class="ce-filtro-label">Canal de envio
                                <select id="ceFiltroCanal" class="ce-select" style="width:100%">
                                    <option value="">Canal (todos)</option>
                                    <option value="whatsapp">WhatsApp</option>
                                    <option value="email">E-mail</option>
                                </select>
                            </label>
                            <label class="ce-filtro-label">Retenção (2ª carga)
                                <select id="ceFiltroRetencao" class="ce-select" style="width:100%">
                                    <option value="">Retenção (todos)</option>
                                    <option value="ativos">Disponíveis p/ envio</option>
                                    <option value="retidos">Retidos (já enviados)</option>
                                </select>
                            </label>

                            <div style="border-top:1px solid #e5e7eb;margin:.5rem 0"></div>
                            <div class="ce-filtro-label" style="font-weight:600;color:var(--text-muted,#6b7280);font-size:.75rem">Filtro avançado <span style="font-weight:400;text-transform:none">(critérios combinados com E)</span></div>
                            <div id="ceFaLista"></div>
                            <button type="button" class="btn-secondary btn-sm" id="ceBtnAddCriterio" style="width:100%;justify-content:center;margin-top:.2rem">
                                <span class="material-symbols-outlined" style="font-size:15px">add</span>
                                Adicionar critério
                            </button>
                            <button type="button" class="btn-secondary btn-sm" id="ceBtnAplicarFiltroAvancado" style="width:100%;justify-content:center;margin-top:.2rem">
                                <span class="material-symbols-outlined" style="font-size:15px">search</span>
                                Aplicar filtro avançado
                            </button>
                        </div>
                    </div>

                    <!-- Seletor de colunas visíveis + reordenação -->
                    <div class="ce-col-picker-wrap" id="ceColPickerWrap">
                        <button type="button" class="btn-secondary" id="ceBtnColunas" title="Mostrar/ocultar e reordenar colunas">
                            <span class="material-symbols-outlined">view_column</span>
                            Colunas
                        </button>
                        <div class="ce-col-picker" id="ceColPicker" style="display:none"></div>
                    </div>
                    <button type="button" class="btn-secondary" id="ceBtnVerSelecionados" title="Mostrar apenas os registros selecionados (em toda a base)" aria-pressed="false">
                        <span class="material-symbols-outlined">filter_alt</span>
                        Ver selecionados
                    </button>
                </div>
                <div class="ce-toolbar-right">
                    <div class="ce-stats" id="ceStats">
                        <span class="ce-stat ce-stat--pendente"><span id="ceStatPendente">0</span> pendentes</span>
                        <span class="ce-stat ce-stat--enviado"><span id="ceStatEnviado">0</span> enviados</span>
                        <span class="ce-stat ce-stat--erro"><span id="ceStatErro">0</span> erros</span>
                    </div>
                    <button type="button" class="btn-secondary" id="btnCeEnviarSelecionados" disabled>
                        <span class="material-symbols-outlined">send</span>
                        Enviar selecionados
                    </button>
                    <div class="ce-col-picker-wrap">
                        <button type="button" class="btn-secondary" id="ceBtnReterMenu" disabled title="Reter/liberar os marcados por canal">
                            <span class="material-symbols-outlined">pause_circle</span>
                            Retenção
                            <span class="material-symbols-outlined" style="font-size:16px">expand_more</span>
                        </button>
                        <div class="ce-col-picker" id="ceReterMenu" style="display:none">
                            <div style="padding:.15rem .6rem;font-size:.7rem;color:var(--text-muted,#9ca3af);text-transform:uppercase;letter-spacing:.03em">Reter (não reenvia até a validade)</div>
                            <button type="button" class="ce-col-picker-item" data-reter="wpp" data-acao="reter">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#25d366;vertical-align:-3px">chat</span>
                                Reter WhatsApp
                            </button>
                            <button type="button" class="ce-col-picker-item" data-reter="email" data-acao="reter">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#2563eb;vertical-align:-3px">mail</span>
                                Reter E-mail
                            </button>
                            <div style="border-top:1px solid #e5e7eb;margin:.35rem 0"></div>
                            <button type="button" class="ce-col-picker-item" data-reter="wpp" data-acao="liberar">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#6b7280;vertical-align:-3px">play_circle</span>
                                Liberar WhatsApp
                            </button>
                            <button type="button" class="ce-col-picker-item" data-reter="email" data-acao="liberar">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#6b7280;vertical-align:-3px">play_circle</span>
                                Liberar E-mail
                            </button>
                        </div>
                    </div>

                    <!-- Menu IMPORTAR — todas as entradas de dados -->
                    <div class="ce-col-picker-wrap" id="ceImportarWrap">
                        <button type="button" class="btn-secondary" id="ceBtnImportarMenu" title="Importar/vincular dados">
                            <span class="material-symbols-outlined">upload</span>
                            Importar
                            <span class="material-symbols-outlined" style="font-size:16px">expand_more</span>
                        </button>
                        <div class="ce-col-picker" id="ceImportarMenu" style="display:none;min-width:230px">
                            <label class="ce-col-picker-item" style="cursor:pointer">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#16a34a;vertical-align:-3px">upload_file</span>
                                Importar planilha
                                <input type="file" id="cePlanilhaInput" accept=".xlsx" style="display:none">
                            </label>
                            <button type="button" class="ce-col-picker-item" id="ceBtnVerPadrao">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#9ca3af;vertical-align:-3px">help</span>
                                Ver padrão da planilha
                            </button>
                            <button type="button" class="ce-col-picker-item" id="btnCeImportarCpf">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#f59e0b;vertical-align:-3px">badge</span>
                                Importar CPFs
                            </button>
                            <button type="button" class="ce-col-picker-item" id="ceBtnVerPadraoCpf">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#9ca3af;vertical-align:-3px">help</span>
                                Ver padrão de CPFs
                            </button>
                            <div style="border-top:1px solid #e5e7eb;margin:.35rem 0"></div>
                            <button type="button" class="ce-col-picker-item" id="btnCeVincularPdf">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#2563eb;vertical-align:-3px">link</span>
                                Vincular PDFs
                            </button>
                            <button type="button" class="ce-col-picker-item" id="btnCeImportarBoletos">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#2563eb;vertical-align:-3px">drive_folder_upload</span>
                                Importar Boletos
                            </button>
                        </div>
                    </div>

                    <!-- Menu FERRAMENTAS — ações administrativas / manutenção -->
                    <div class="ce-col-picker-wrap" id="ceFerramentasWrap">
                        <button type="button" class="btn-secondary" id="ceBtnFerramentasMenu" title="Ferramentas e manutenção">
                            <span class="material-symbols-outlined">build</span>
                            Ferramentas
                            <span class="material-symbols-outlined" style="font-size:16px">expand_more</span>
                        </button>
                        <div class="ce-col-picker" id="ceFerramentasMenu" style="display:none;min-width:220px">
                            <button type="button" class="ce-col-picker-item" id="btnCeNovoContrato">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#16a34a;vertical-align:-3px">person_add</span>
                                Novo contrato
                            </button>
                            <button type="button" class="ce-col-picker-item" id="ceBtnSelecao">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#2563eb;vertical-align:-3px">rule</span>
                                Seleção avançada
                            </button>
                            <button type="button" class="ce-col-picker-item" id="ceBtnValidarVinculos">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#0891b2;vertical-align:-3px">fact_check</span>
                                Validar vínculos
                            </button>
                            <div style="border-top:1px solid #e5e7eb;margin:.35rem 0"></div>
                            <button type="button" class="ce-col-picker-item" id="btnCePadronizar">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#7c3aed;vertical-align:-3px">auto_fix_high</span>
                                Padronizar campos
                            </button>
                            <button type="button" class="ce-col-picker-item" id="btnCeDesvinularTodos">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#ef4444;vertical-align:-3px">link_off</span>
                                Desvincular todos
                            </button>
                        </div>
                    </div>

                    <div class="ce-col-picker-wrap" id="ceExportWrap">
                        <button type="button" class="btn-secondary" id="ceBtnExportar" title="Exportar dados">
                            <span class="material-symbols-outlined">download</span>
                            Exportar
                        </button>
                        <div class="ce-col-picker" id="ceExportMenu" style="display:none">
                            <div style="padding:.4rem .6rem .5rem;border-bottom:1px solid #e5e7eb;margin-bottom:.3rem">
                                <small style="display:block;font-weight:600;color:var(--text-muted,#6b7280);margin-bottom:.35rem">Escopo</small>
                                <label style="display:flex;align-items:center;gap:.4rem;font-size:.82rem;padding:.15rem 0;cursor:pointer">
                                    <input type="radio" name="ceExportEscopo" id="ceExportEscopoTodos" value="todos" checked>
                                    Todos <small style="color:var(--text-muted,#9ca3af)">(respeita busca/status atual)</small>
                                </label>
                                <label style="display:flex;align-items:center;gap:.4rem;font-size:.82rem;padding:.15rem 0;cursor:pointer">
                                    <input type="radio" name="ceExportEscopo" id="ceExportEscopoMarcados" value="marcados">
                                    Somente marcados <small id="ceExportCountMarcados" style="color:var(--text-muted,#9ca3af)"></small>
                                </label>
                                <label style="display:flex;align-items:center;gap:.4rem;font-size:.82rem;padding:.15rem 0;cursor:pointer">
                                    <input type="radio" name="ceExportEscopo" id="ceExportEscopoDesmarcados" value="desmarcados">
                                    Somente desmarcados <small style="color:var(--text-muted,#9ca3af)">(toda a base)</small>
                                </label>
                            </div>
                            <button type="button" class="ce-col-picker-item" id="ceBtnExportCsv">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#166534;vertical-align:-3px">table_view</span>
                                Exportar CSV
                            </button>
                            <button type="button" class="ce-col-picker-item" id="ceBtnExportJson">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#1e3a8a;vertical-align:-3px">data_object</span>
                                Exportar JSON
                            </button>
                            <button type="button" class="ce-col-picker-item" id="ceBtnExportLinks">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#25d366;vertical-align:-3px">whatsapp</span>
                                Exportar links WPP
                            </button>
                            <div style="border-top:1px solid #e5e7eb;margin:.35rem 0"></div>
                            <div style="padding:.15rem .6rem;font-size:.7rem;color:var(--text-muted,#9ca3af);text-transform:uppercase;letter-spacing:.03em">Pendências (check)</div>
                            <button type="button" class="ce-col-picker-item" id="ceBtnExportSemCpf">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#b45309;vertical-align:-3px">person_off</span>
                                Exportar sem CPF
                            </button>
                            <button type="button" class="ce-col-picker-item" id="ceBtnExportSemBoleto">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#b45309;vertical-align:-3px">description_off</span>
                                Exportar sem boleto vinculado
                            </button>
                            <button type="button" class="ce-col-picker-item" id="ceBtnExportVinculoQuebrado">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#dc2626;vertical-align:-3px">link_off</span>
                                Exportar vínculo quebrado
                            </button>
                        </div>
                    </div>

                    <!-- Snapshot -->
                    <div class="ce-col-picker-wrap" id="ceSnapshotWrap">
                        <button type="button" class="btn-secondary" id="ceBtnSnapshot" title="Salvar ou carregar snapshot da tabela">
                            <span class="material-symbols-outlined">camera</span>
                            Snapshot
                            <span class="material-symbols-outlined" style="font-size:16px">expand_more</span>
                        </button>
                        <div class="ce-col-picker" id="ceSnapshotMenu" style="display:none;min-width:200px">
                            <button type="button" class="ce-col-picker-item" id="btnCeSnapshotSalvar">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#16a34a;vertical-align:-3px">save</span>
                                Salvar snapshot
                            </button>
                            <button type="button" class="ce-col-picker-item" id="btnCeSnapshotCarregar">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#b45309;vertical-align:-3px">history</span>
                                Carregar snapshot
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="ce-progress" id="ceProgress" style="display:none">
                <span class="material-symbols-outlined ce-spin">autorenew</span>
                <span id="ceProgressMsg">Importando…</span>
            </div>

            <!-- Cabeçalho da grid: snapshot (esquerda) + paginação topo-direita na MESMA linha -->
            <div class="ce-grid-headline" style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;margin-bottom:.5rem">
                <div id="ceSnapshotInfo" style="display:none;font-size:.8rem;color:#1e40af;background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:.5rem .75rem"></div>

                <div class="ce-grid-topbar" id="ceGridTopbar" style="display:none;margin-left:auto;justify-content:flex-end;align-items:center;gap:.5rem">
                    <span id="cePagInfoTop" style="font-size:.8rem;color:var(--text-muted,#6b7280)"></span>
                    <button type="button" class="btn-secondary btn-sm" id="ceFirstPageTop" title="Primeira página">&#171;</button>
                    <button type="button" class="btn-secondary btn-sm" id="cePrevPageTop" title="Anterior">&#8249;</button>
                    <span style="font-size:.8rem;color:var(--text-muted,#6b7280);display:inline-flex;align-items:center;gap:.3rem">
                        ir p/
                        <input type="number" id="cePageInputTop" min="1" style="width:56px;padding:.2rem .35rem;border:1px solid #e5e7eb;border-radius:6px;text-align:center;font-size:.8rem">
                    </span>
                    <button type="button" class="btn-secondary btn-sm" id="ceNextPageTop" title="Próxima">&#8250;</button>
                    <button type="button" class="btn-secondary btn-sm" id="ceLastPageTop" title="Última página">&#187;</button>
                </div>
            </div>

            <!-- Tabela completa -->
            <div class="ce-table-wrap">
                <table class="notifications-table ce-table" id="ceTable">
                    <thead>
                        <tr>
                            <th style="width:36px"><input type="checkbox" id="ceCkAll" title="Selecionar todos"></th>
                            <th>Protocolo</th>
                            <th>Contrato</th>
                            <th>Nome do titular</th>
                            <th>Autorização</th>
                            <th>Meio de envio</th>
                            <th>WhatsApp / Número</th>
                            <th>Outros telefones</th>
                            <th>E-mail</th>
                            <th>Status</th>
                            <th>Envio</th>
                            <th style="width:70px; text-align:center">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="ceTbody">
                        <tr><td colspan="12" class="ce-empty">Nenhum registro. Importe uma planilha.</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- Paginação (rodapé) — espelha os controles do topo -->
            <div class="ce-grid-topbar" id="cePagination" style="display:none;justify-content:flex-end;align-items:center;gap:.5rem;margin-top:.5rem">
                <span id="cePagInfo" style="font-size:.8rem;color:var(--text-muted,#6b7280)"></span>
                <button type="button" class="btn-secondary btn-sm" id="ceFirstPage" title="Primeira página">&#171;</button>
                <button type="button" class="btn-secondary btn-sm" id="cePrevPage" title="Anterior">&#8249;</button>
                <span style="font-size:.8rem;color:var(--text-muted,#6b7280);display:inline-flex;align-items:center;gap:.3rem">
                    ir p/
                    <input type="number" id="cePageInput" min="1" style="width:56px;padding:.2rem .35rem;border:1px solid #e5e7eb;border-radius:6px;text-align:center;font-size:.8rem">
                </span>
                <button type="button" class="btn-secondary btn-sm" id="ceNextPage" title="Próxima">&#8250;</button>
                <button type="button" class="btn-secondary btn-sm" id="ceLastPage" title="Última página">&#187;</button>
            </div>
        </div>
    </details>

    <!-- ACCORDION 2 — Templates de E-mail -->
    <details class="automation-card automation-accordion" id="accordionTemplatesEmail">
        <summary class="automation-card-head">
            <span class="material-symbols-outlined">mail_outline</span>
            <div>
                <h3>Templates de E-mail</h3>
                <p>Crie e gerencie modelos de e-mail com assunto, corpo HTML e arquivo PDF vinculado.</p>
            </div>
        </summary>
        <div class="automation-accordion-body">
            <div class="automation-actions" style="margin-bottom:1rem">
                <button type="button" class="btn-add-type" id="btnCeNovoTemplate">
                    <span class="material-symbols-outlined">add</span>
                    Novo template
                </button>
            </div>

            <div class="ce-table-wrap">
                <table class="notifications-table ce-table">
                    <thead>
                        <tr>
                            <th>Nome do template</th>
                            <th>Canal</th>
                            <th>Tipo de protocolo</th>
                            <th>Assunto</th>
                            <th>Arquivo vinculado</th>
                            <th>Atualizado em</th>
                            <th style="width:100px; text-align:center">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="ceTplTbody">
                        <tr><td colspan="7" class="ce-empty">Nenhum template cadastrado.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </details>

    <!-- ACCORDION 3 — Indexador de PDFs -->
    <details class="automation-card automation-accordion" id="accordionPdfIndexer">
        <summary class="automation-card-head">
            <span class="material-symbols-outlined">picture_as_pdf</span>
            <div>
                <h3>Indexador de PDFs</h3>
                <p>Lê recursivamente <code>contratos_anexos/</code> (arquivos já vinculados), extrai dados de cada boleto e gera <code>index.json</code>.</p>
            </div>
        </summary>
        <div class="automation-accordion-body">

            <div class="pdfidx-dir-info" id="pdfIdxDirInfo">
                <span class="material-symbols-outlined" style="font-size:16px">folder_open</span>
                <span style="white-space:nowrap">Escaneando: includes/docs/</span>
                <input type="text" id="pdfIdxDirInput" value="contratos_anexos"
                       style="flex:1;min-width:140px;max-width:280px;font-size:.82rem;padding:.3rem .5rem;border:1px solid #cbd5e1;border-radius:var(--ui-radius-md,6px)"
                       title="Subpasta dentro de includes/docs/ a ser escaneada">
                <span style="white-space:nowrap">/</span>
                <button type="button" id="pdfIdxDirReset" title="Restaurar padrão (contratos_anexos)"
                        style="display:inline-flex;align-items:center;gap:4px;font-size:.78rem;padding:.3rem .6rem;border:1px solid #cbd5e1;border-radius:var(--ui-radius-md,6px);background:#fff;color:#475569;cursor:pointer">
                    <span class="material-symbols-outlined" style="font-size:15px">restart_alt</span>
                    Padrão
                </button>
            </div>

            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:.75rem 0 1rem">
                <button type="button" id="pdfIdxBtn" onclick="pdfIndexarPdfs()"
                        style="display:inline-flex;align-items:center;gap:6px;font-size:.875rem;padding:.45rem 1rem;background:var(--custom-gradient)!important;color:#fff;border:none;border-radius:var(--ui-radius-md,8px);cursor:pointer;font-weight:600">
                    <span class="material-symbols-outlined" style="font-size:17px">manage_search</span>
                    Indexar PDFs
                </button>
                <a id="pdfIdxDownload" href="includes/api/contratos/download_pdf_index.php"
                   data-no-loader
                   style="display:none;align-items:center;gap:6px;font-size:.875rem;padding:.45rem 1rem;border:1px solid #cbd5e1;border-radius:var(--ui-radius-md,8px);color:#475569;text-decoration:none;font-weight:600">
                    <span class="material-symbols-outlined" style="font-size:17px">download</span>
                    Baixar index.json
                </a>
                <span id="pdfIdxIndexadoEm" style="font-size:.8rem;color:var(--text-muted,#6b7280)"></span>
            </div>

            <div id="pdfIdxFalhas" style="display:none;margin-bottom:1rem;padding:.75rem 1rem;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;font-size:12.5px;color:#991b1b"></div>
            <div id="pdfIdxStats" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:1rem"></div>

            <div class="ce-toolbar">
                <div class="ce-toolbar-left">
                    <input type="text" id="pdfIdxBusca" class="ce-input-search" placeholder="Buscar nome, contrato, arquivo…">
                </div>
                <div class="ce-toolbar-right">
                    <span id="pdfIdxTotal" style="font-size:.82rem;color:var(--text-muted,#6b7280)"></span>
                </div>
            </div>

            <div style="overflow-x:auto">
                <table class="ce-table" id="pdfIdxTable">
                    <thead>
                        <tr>
                            <th>Arquivo</th>
                            <th>Nome Titular</th>
                            <th>Contrato</th>
                            <th>Vencimento</th>
                            <th>Valor Total</th>
                            <th>Período</th>
                            <th>CEP</th>
                            <th style="width:70px;text-align:center">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="pdfIdxTbody"><tr><td colspan="8" class="ce-empty">Carregando…</td></tr></tbody>
                </table>
            </div>

            <!-- Paginação (topo + rodapé) injetada por window.criarPagerTopo('pdfIdxTable') -->

        </div>
    </details>

    <!-- ACCORDION 4 — Gerar Boleto (arquivo dos Correios) -->
    <details class="automation-card automation-accordion" id="accordionBoletoCorreios">
        <summary class="automation-card-head">
            <span class="material-symbols-outlined">local_post_office</span>
            <div>
                <h3>Gerar Boleto — Arquivo Correios
                    <span class="ce-badge ce-badge--total" id="crBadgeTotal" style="display:none"></span>
                </h3>
                <p>Lê o arquivo <code>includes/correios/*.txt</code> (layout e-Carta) e gera o DAE em PDF por registro.</p>
            </div>
        </summary>
        <div class="automation-accordion-body">

            <div class="ce-toolbar">
                <div class="ce-toolbar-left">
                    <label class="ce-filtro-label" style="margin:0;display:flex;align-items:center;gap:6px;white-space:nowrap">
                        <span class="material-symbols-outlined" style="font-size:18px;color:var(--text-muted,#6b7280)">folder_open</span>
                        <span>Arquivo:</span>
                        <select id="crSeletorArquivo" class="ce-select" title="Arquivo dos Correios" style="min-width:220px;max-width:320px">
                            <option value="">Carregando arquivos…</option>
                        </select>
                    </label>
                    <input type="text" id="crBusca" class="ce-input-search" placeholder="Buscar nome, contrato, cidade…">

                    <!-- Filtros -->
                    <div class="ce-col-picker-wrap" id="crFiltrosWrap">
                        <button type="button" class="btn-secondary" id="crBtnFiltrosMenu" title="Filtrar registros">
                            <span class="material-symbols-outlined">filter_list</span>
                            Filtros<span id="crFiltrosCount" class="ce-badge ce-badge--total" style="display:none"></span>
                            <span class="material-symbols-outlined" style="font-size:16px">expand_more</span>
                        </button>
                        <div class="ce-col-picker" id="crFiltrosMenu" style="display:none;min-width:220px;padding:.75rem;left:0;right:auto">
                            <button type="button" class="btn-secondary btn-sm" id="crBtnLimparFiltros" style="width:100%;justify-content:center;margin-bottom:.6rem">
                                <span class="material-symbols-outlined" style="font-size:15px">filter_alt_off</span>
                                Limpar filtros
                            </button>
                            <label class="ce-filtro-label">Modelo de boleto
                                <select id="crFiltroModelo" class="ce-select" style="width:100%">
                                    <option value="">Todos os modelos</option>
                                    <option value="1">Modelo 1</option>
                                    <option value="2">Modelo 2</option>
                                    <option value="3">Modelo 3</option>
                                    <option value="4">Modelo 4</option>
                                </select>
                            </label>
                            <label class="ce-filtro-label">Com boleto gerado
                                <select id="crFiltroGerado" class="ce-select" style="width:100%">
                                    <option value="">Todos</option>
                                    <option value="sim">Gerado</option>
                                    <option value="nao">Não gerado</option>
                                </select>
                            </label>
                        </div>
                    </div>

                    <!-- Colunas -->
                    <div class="ce-col-picker-wrap" id="crColPickerWrap">
                        <button type="button" class="btn-secondary" id="crBtnColunas" title="Mostrar/ocultar colunas">
                            <span class="material-symbols-outlined">view_column</span>
                            Colunas
                        </button>
                        <div class="ce-col-picker" id="crColPicker" style="display:none"></div>
                    </div>

                    <button type="button" class="btn-secondary" id="crBtnVerSelecionados" title="Mostrar apenas os registros selecionados" aria-pressed="false">
                        <span class="material-symbols-outlined">filter_alt</span>
                        Ver selecionados
                    </button>
                </div>

                <div class="ce-toolbar-right">
                    <div class="ce-stats" id="crStats">
                        <span class="ce-stat"><span id="crStatTotal">0</span> registros</span>
                        <span class="ce-stat ce-stat--enviado"><span id="crStatGerados">0</span> gerados</span>
                        <span class="ce-stat ce-stat--pendente"><span id="crStatPendentes">0</span> pendentes</span>
                    </div>

                    <button type="button" class="btn-secondary" id="crBtnGerarSelecionados" disabled>
                        <span class="material-symbols-outlined">picture_as_pdf</span>
                        Gerar selecionados
                    </button>

                    <div class="ce-col-picker-wrap" id="crEmailWrap">
                        <button type="button" class="btn-secondary" id="crBtnEmailMenu" title="Enviar e-mail para os selecionados" disabled>
                            <span class="material-symbols-outlined">mail</span>
                            E-mail
                            <span class="material-symbols-outlined" style="font-size:16px">expand_more</span>
                        </button>
                        <div class="ce-col-picker" id="crEmailMenu" style="display:none;min-width:260px;padding:.75rem">
                            <label class="ce-filtro-label" style="margin:0">Modelo de e-mail
                                <select id="crTemplateEmail" class="ce-select" style="width:100%">
                                    <option value="">— selecione —</option>
                                </select>
                            </label>
                            <button type="button" class="btn-secondary btn-sm" id="crBtnAplicarTemplate" style="width:100%;justify-content:center;margin-top:.5rem">
                                <span class="material-symbols-outlined" style="font-size:15px">check</span>
                                Aplicar modelo aos selecionados
                            </button>
                            <div style="border-top:1px solid #e5e7eb;margin:.5rem 0"></div>
                            <button type="button" class="btn-secondary btn-sm" id="crBtnEnviarEmail" style="width:100%;justify-content:center">
                                <span class="material-symbols-outlined" style="font-size:15px">send</span>
                                Enviar e-mail agora
                            </button>
                        </div>
                    </div>

                    <div class="ce-col-picker-wrap" id="crAcoesWrap">
                        <button type="button" class="btn-secondary" id="crBtnAcoesMenu" title="Ações do arquivo">
                            <span class="material-symbols-outlined">upload</span>
                            Ações
                            <span class="material-symbols-outlined" style="font-size:16px">expand_more</span>
                        </button>
                        <div class="ce-col-picker" id="crAcoesMenu" style="display:none;min-width:230px">
                            <label class="ce-col-picker-item" style="cursor:pointer">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#16a34a;vertical-align:-3px">upload_file</span>
                                Enviar arquivo .txt
                                <input type="file" id="crFileInput" accept=".txt,text/plain" style="display:none">
                            </label>
                            <div style="padding:.5rem .6rem .25rem">
                                <label class="ce-filtro-label" style="margin:0">Modelo padrão do arquivo
                                    <select id="crModeloPadrao" class="ce-select" style="width:100%">
                                        <option value="">Padrão (Modelo 1)</option>
                                        <option value="1">Modelo 1</option>
                                        <option value="2">Modelo 2</option>
                                        <option value="3">Modelo 3</option>
                                        <option value="4">Modelo 4</option>
                                    </select>
                                </label>
                            </div>
                            <div style="border-top:1px solid #e5e7eb;margin:.35rem 0"></div>
                            <button type="button" class="ce-col-picker-item" id="crBtnExcluirArquivo">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#ef4444;vertical-align:-3px">delete</span>
                                Excluir arquivo atual
                            </button>
                        </div>
                    </div>

                    <div class="ce-col-picker-wrap" id="crFerramentasWrap">
                        <button type="button" class="btn-secondary" id="crBtnFerramentasMenu" title="Ferramentas">
                            <span class="material-symbols-outlined">build</span>
                            Ferramentas
                            <span class="material-symbols-outlined" style="font-size:16px">expand_more</span>
                        </button>
                        <div class="ce-col-picker" id="crFerramentasMenu" style="display:none;min-width:200px">
                            <button type="button" class="ce-col-picker-item" id="crBtnExcluirSelecionados">
                                <span class="material-symbols-outlined" style="font-size:15px;color:#ef4444;vertical-align:-3px">delete_sweep</span>
                                Excluir selecionados
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="ce-table-wrap">
                <table class="notifications-table ce-table" id="crTable">
                    <thead>
                        <tr>
                            <th style="width:36px"><input type="checkbox" id="crCkAll" title="Selecionar todos"></th>
                            <th>Nome</th>
                            <th>Cidade/UF</th>
                            <th>Contrato</th>
                            <th>Vencimento</th>
                            <th>Total</th>
                            <th>Modelo</th>
                            <th>E-mail</th>
                            <th>Envio</th>
                            <th style="width:90px;text-align:center">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="crTbody">
                        <tr><td colspan="10" class="ce-empty">Nenhum arquivo selecionado. Envie um .txt dos Correios.</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- Paginação (topo + rodapé) injetada por window.criarPagerTopo('crTable') -->
        </div>
    </details>

</section>

<!-- Modal: editar registro Correios -->
<div class="modal-backdrop" id="crModalEditRegistroBackdrop"></div>
<div class="modal" id="crModalEditRegistro" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:780px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">edit</span>
                <div>
                    <h3>Editar registro</h3>
                    <small id="crEditArquivoLabel" style="color:rgba(255,255,255,.75);font-size:.75rem;font-weight:400">—</small>
                </div>
            </div>
            <button class="modal-close" id="crModalEditRegistroClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body" style="padding:1.25rem;background:#f8fafc">
            <input type="hidden" id="crEditId">

            <style>
                .cr-edit-section { margin-bottom:1.1rem;background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:1rem; }
                .cr-edit-section h4 { margin:0 0 .75rem;font-size:.8rem;font-weight:600;color:#475569;text-transform:uppercase;letter-spacing:.04em;display:flex;align-items:center;gap:6px; }
                .cr-edit-grid { display:grid;grid-template-columns:repeat(2,1fr);gap:.65rem 1rem; }
                @media (max-width:600px){ .cr-edit-grid { grid-template-columns:1fr; } }
                .cr-edit-field { display:flex;flex-direction:column;gap:.2rem; }
                .cr-edit-field.full { grid-column:1 / -1; }
                .cr-edit-field label { font-size:.78rem;color:#64748b;font-weight:500; }
                .cr-edit-field .form-control { font-size:.85rem;padding:.45rem .65rem;border:1px solid #cbd5e1;border-radius:6px;background:#fff;color:#1e293b; }
                .cr-edit-field .form-control[readonly] { background:#f1f5f9;color:#475569;cursor:not-allowed; }
                .cr-edit-field .form-control:focus { border-color:var(--custom-primary,#2f86d3);outline:none;box-shadow:0 0 0 3px rgba(47,134,211,.12); }
            </style>

            <div class="cr-edit-section">
                <h4><span class="material-symbols-outlined" style="font-size:16px">person</span> Dados do destinatário</h4>
                <div class="cr-edit-grid">
                    <div class="cr-edit-field full">
                        <label for="crEditNome">Nome</label>
                        <input type="text" id="crEditNome" class="form-control" readonly>
                    </div>
                    <div class="cr-edit-field full">
                        <label for="crEditEndereco">Endereço</label>
                        <input type="text" id="crEditEndereco" class="form-control" readonly>
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditBairro">Bairro</label>
                        <input type="text" id="crEditBairro" class="form-control" readonly>
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditMunicipio">Município / UF</label>
                        <div style="display:flex;gap:.5rem">
                            <input type="text" id="crEditMunicipio" class="form-control" readonly style="flex:2">
                            <input type="text" id="crEditUf" class="form-control" readonly style="flex:1">
                        </div>
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditCep">CEP</label>
                        <input type="text" id="crEditCep" class="form-control" readonly>
                    </div>
                </div>
            </div>

            <div class="cr-edit-section">
                <h4><span class="material-symbols-outlined" style="font-size:16px">description</span> Dados do documento</h4>
                <div class="cr-edit-grid">
                    <div class="cr-edit-field">
                        <label for="crEditContrato">Nº Contrato</label>
                        <input type="text" id="crEditContrato" class="form-control" readonly>
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditDocumento">Nº Documento</label>
                        <input type="text" id="crEditDocumento" class="form-control" readonly>
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditPrt">PRT</label>
                        <input type="text" id="crEditPrt" class="form-control" readonly>
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditMesAno">Mês/Ano de referência</label>
                        <input type="text" id="crEditMesAno" class="form-control" readonly>
                    </div>
                </div>
            </div>

            <div class="cr-edit-section">
                <h4><span class="material-symbols-outlined" style="font-size:16px">payments</span> Valores</h4>
                <div class="cr-edit-grid">
                    <div class="cr-edit-field">
                        <label for="crEditEncMensal">Encargo mensal</label>
                        <input type="text" id="crEditEncMensal" class="form-control" readonly>
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditDifPrestacao">Dif. prestação</label>
                        <input type="text" id="crEditDifPrestacao" class="form-control" readonly>
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditFgtsSub">FGTS subsídio</label>
                        <input type="text" id="crEditFgtsSub" class="form-control" readonly>
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditAcresAbat">Acréscimos / Abatimentos</label>
                        <input type="text" id="crEditAcresAbat" class="form-control" readonly>
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditOnusAtraso">Ônus / Atraso</label>
                        <input type="text" id="crEditOnusAtraso" class="form-control" readonly>
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditTotal">Total a pagar</label>
                        <input type="text" id="crEditTotal" class="form-control" readonly>
                    </div>
                </div>
            </div>

            <div class="cr-edit-section">
                <h4><span class="material-symbols-outlined" style="font-size:16px">event</span> Vencimento e pagamento</h4>
                <div class="cr-edit-grid">
                    <div class="cr-edit-field">
                        <label for="crEditVencimento">Vencimento</label>
                        <input type="text" id="crEditVencimento" class="form-control" readonly>
                    </div>
                    <div class="cr-edit-field full">
                        <label for="crEditLinhaDigitavel">Linha digitável</label>
                        <input type="text" id="crEditLinhaDigitavel" class="form-control" readonly>
                    </div>
                </div>
            </div>

            <div class="cr-edit-section" style="border-color:var(--custom-primary,#2f86d3);background:#f0f9ff">
                <h4><span class="material-symbols-outlined" style="font-size:16px">tune</span> Configurações editáveis</h4>
                <div class="cr-edit-grid">
                    <div class="cr-edit-field">
                        <label for="crEditEmail">E-mail</label>
                        <input type="email" id="crEditEmail" class="form-control" placeholder="email@exemplo.com">
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditValidade">Validade do link</label>
                        <input type="date" id="crEditValidade" class="form-control">
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditModelo">Modelo de boleto (DAE)</label>
                        <select id="crEditModelo" class="form-control">
                            <option value="">Padrão (Modelo 1)</option>
                            <option value="1">Modelo 1</option>
                            <option value="2">Modelo 2</option>
                            <option value="3">Modelo 3</option>
                            <option value="4">Modelo 4</option>
                        </select>
                    </div>
                    <div class="cr-edit-field">
                        <label for="crEditTemplate">Modelo de e-mail</label>
                        <select id="crEditTemplate" class="form-control">
                            <option value="">— nenhum —</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal-footer" style="display:flex;justify-content:flex-end;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid #e2e8f0;background:#fff">
            <button type="button" class="btn-secondary" id="crModalEditRegistroCancelar" style="min-width:120px;justify-content:center">Cancelar</button>
            <button type="button" class="btn-add-type" id="crBtnSalvarRegistro" style="min-width:120px;justify-content:center">
                <span class="material-symbols-outlined">save</span>
                Salvar
            </button>
        </div>
    </div>
</div>

<div class="modal" id="ceModalImportFlow" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:480px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">upload_file</span>
                <h3>Importar planilha</h3>
            </div>
        </div>
        <div class="modal-body" style="padding:1.5rem">

            <!-- Estado 1: analisando -->
            <div id="ceImpFlowAnalisando" style="display:flex;flex-direction:column;align-items:center;gap:1rem;padding:1rem 0;text-align:center">
                <span class="material-symbols-outlined ce-spin" style="font-size:2.6rem;color:var(--custom-primary,#16a34a)">manage_search</span>
                <div>
                    <strong style="display:block;font-size:.95rem">Analisando padrão da planilha…</strong>
                    <small style="color:var(--text-muted,#6b7280)">Conferindo colunas, tipos e tamanhos de campo. Nenhum dado é alterado nesta etapa.</small>
                </div>
            </div>

            <!-- Estado 2: validado — resumo + confirmação -->
            <div id="ceImpFlowCheck" style="display:none">
                <div style="display:flex;align-items:center;gap:.6rem;margin-bottom:1rem">
                    <span class="material-symbols-outlined" style="font-size:2rem;color:#16a34a">check_circle</span>
                    <strong style="font-size:.95rem">Planilha validada com sucesso</strong>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem;margin-bottom:.75rem">
                    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:.65rem .75rem;text-align:center">
                        <div id="ceImpFlowTotalLinhas" style="font-size:1.4rem;font-weight:600;color:#166534">0</div>
                        <div style="font-size:.72rem;color:#15803d;margin-top:2px">Linhas na planilha</div>
                    </div>
                    <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:.65rem .75rem;text-align:center">
                        <div id="ceImpFlowNovos" style="font-size:1.4rem;font-weight:600;color:#1e40af">0</div>
                        <div style="font-size:.72rem;color:#1d4ed8;margin-top:2px">Contratos novos</div>
                    </div>
                </div>
                <p style="font-size:.82rem;color:var(--text-muted,#6b7280);margin:0 0 .75rem">
                    <span id="ceImpFlowAtualizacoes">0</span> contrato(s) já existente(s) terão CPF/PDF/validade preservados.
                    A base atual tem <span id="ceImpFlowTotalAtual">0</span> registro(s).
                </p>
                <div id="ceImpFlowAvisos" style="display:none;font-size:.8rem;color:#92400e;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:.6rem .75rem;margin-bottom:.75rem"></div>
                <p style="font-size:.8rem;color:#b45309;margin:0 0 .25rem;display:flex;align-items:center;gap:.3rem">
                    <span class="material-symbols-outlined" style="font-size:15px">warning</span>
                    A importação substitui os contratos atuais. Um backup automático é salvo antes de gravar.
                </p>
            </div>

            <!-- Estado 3: gravando -->
            <div id="ceImpFlowGravando" style="display:none;flex-direction:column;align-items:center;gap:1rem;padding:1rem 0;text-align:center">
                <span class="material-symbols-outlined ce-spin" style="font-size:2.6rem;color:var(--custom-primary,#16a34a)">save</span>
                <div>
                    <strong style="display:block;font-size:.95rem">Gravando importação…</strong>
                    <small style="color:var(--text-muted,#6b7280)">Backup salvo. Aplicando alterações em transação segura.</small>
                </div>
            </div>

        </div>
        <div class="modal-footer" id="ceImpFlowFooter" style="display:none;justify-content:flex-end;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
            <button type="button" class="btn-secondary" id="ceImpFlowCancelar" style="font-size:.875rem;padding:.45rem 1rem;justify-content:center">Cancelar</button>
            <button type="button" class="btn-add-type" id="ceImpFlowConfirmar" style="font-size:.875rem;padding:.45rem 1rem;justify-content:center">
                <span class="material-symbols-outlined" style="font-size:18px">check</span>
                Confirmar importação
            </button>
        </div>
    </div>
</div>

<!-- Modal: erros detalhados de importação (planilha padrão) -->
<div class="modal-backdrop" id="ceModalValidarBackdrop"></div>
<div class="modal" id="ceModalValidar" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:560px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">fact_check</span>
                <h3>Validação de vínculos</h3>
            </div>
            <button class="modal-close" id="ceModalValidarClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body" style="padding:1.25rem;max-height:65vh;overflow-y:auto">
            <div id="ceValidarBody"></div>
        </div>
        <div class="modal-footer" style="display:flex;justify-content:flex-end;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalValidarFechar" style="min-width:120px;justify-content:center">Fechar</button>
        </div>
    </div>
</div>

<div class="modal" id="ceModalImportErros" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:640px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:#dc2626">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">error</span>
                <h3 id="ceImportErrosTitle">Erros na importação</h3>
            </div>
            <button class="modal-close" id="ceModalImportErrosClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body" style="padding:1.25rem;max-height:65vh;overflow-y:auto">
            <p id="ceImportErrosMsg" style="font-size:.875rem;color:var(--text-muted,#6b7280);margin:0 0 1rem"></p>
            <div id="ceImportErrosBody"></div>
        </div>
        <div class="modal-footer" style="display:flex;justify-content:flex-end;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalImportErrosFechar" style="min-width:120px;justify-content:center">Fechar</button>
        </div>
    </div>
</div>

<!-- Modal: planilha padrão de importação -->
<div class="modal" id="ceModalPadrao" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:640px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">table_view</span>
                <h3>Planilha padrão de importação</h3>
            </div>
            <button class="modal-close" id="ceModalPadraoClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body" style="padding:1.25rem;max-height:65vh;overflow-y:auto">
            <p style="font-size:.875rem;color:var(--text-muted,#6b7280);margin:0 0 1rem">
                Arquivo <strong>.xlsx</strong> com <strong>uma aba</strong>, cabeçalho na <strong>1ª linha</strong>
                e os dados a partir da <strong>2ª linha</strong>. <strong>As colunas são identificadas pelo nome do
                cabeçalho</strong> — a ordem não importa, e colunas extras são ignoradas. Use um dos nomes abaixo
                (sem acentuação estrita: "Nome"/"Nome do Titular" funcionam igual):
            </p>
            <table class="ce-table ce-table--compact" style="width:100%;font-size:.82rem">
                <thead>
                    <tr><th>Campo</th><th>Obrigatório</th><th>Exemplo</th></tr>
                </thead>
                <tbody>
                    <tr><td>Protocolo</td><td style="text-align:center">Sim</td><td><small>0015-2509250000060</small></td></tr>
                    <tr><td>N° Contrato</td><td style="text-align:center">Sim</td><td><small>000.001.0187.000000076-4</small></td></tr>
                    <tr><td>Nome (ou Nome do Titular)</td><td style="text-align:center">Sim</td><td><small>FULANO DE TAL DA SILVA</small></td></tr>
                    <tr><td>Autorização</td><td style="text-align:center">Não</td><td><small>Sim / Não</small></td></tr>
                    <tr><td>Meio de envio <small>(ou Via WhatsApp + Via E-mail)</small></td><td style="text-align:center">Não</td><td><small>WhatsApp e E-mail</small></td></tr>
                    <tr><td>WhatsApp</td><td style="text-align:center">Não</td><td><small>35999998888</small></td></tr>
                    <tr><td>Telefone, Telefone 1, 2, 3</td><td style="text-align:center">Não</td><td><small>3533334444</small></td></tr>
                    <tr><td>E-mail, E-mail 2</td><td style="text-align:center">Não</td><td><small>fulano@exemplo.com</small></td></tr>
                </tbody>
            </table>
            <p style="font-size:.8rem;color:var(--text-muted,#6b7280);margin:1rem 0 0">
                <span class="material-symbols-outlined" style="font-size:15px;vertical-align:-3px;color:#d97706">warning</span>
                A importação <strong>substitui</strong> todos os contratos atuais (CPF, PDF e validade de link vinculados são preservados por N° Contrato).
            </p>
        </div>
        <div class="modal-footer" style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalPadraoFechar" style="min-width:120px;justify-content:center">Fechar</button>
            <a href="includes/api/contratos/modelo_planilha.php" download class="btn-add-type" data-no-loader
               style="min-width:120px;justify-content:center;text-decoration:none">
                <span class="material-symbols-outlined">download</span>
                Baixar modelo .xlsx
            </a>
        </div>
    </div>
</div>

<!-- Modal: ajuda / visão geral do processo de Contratos Importados -->
<div class="modal" id="ceModalAjudaContratos" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:680px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">help</span>
                <h3>Como funciona — Contratos Importados</h3>
            </div>
            <button class="modal-close" id="ceModalAjudaContratosClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body ce-ajuda-body" style="padding:1.25rem;max-height:70vh;overflow-y:auto">

            <div class="ce-ajuda-item">
                <span class="material-symbols-outlined" style="color:#ef4444">folder</span>
                <div>
                    <strong>Onde ficam os arquivos de boleto (PDF)</strong>
                    <p>Depois de vinculado, o arquivo fica salvo em <code>includes/docs/contratos_anexos/</code>.
                    Esse é o único diretório usado para gerar links e anexar e-mails — nenhuma das formas de
                    importar deixa o arquivo "solto" em outro lugar.</p>
                </div>
            </div>

            <div class="ce-ajuda-item">
                <span class="material-symbols-outlined" style="color:#2563eb">upload_file</span>
                <div>
                    <strong>3 formas de vincular um boleto a um contrato</strong>
                    <ul>
                        <li><strong>Botão 📄 na linha da grid</strong> — anexa 1 PDF a 1 contrato específico. Só funciona se o registro já tiver CPF cadastrado.</li>
                        <li><strong>Vincular PDFs</strong> — casa por N° Contrato ou CPF os arquivos que já estiverem em <code>includes/docs/contratos_pdf_import/</code> (pasta fixa no servidor).</li>
                        <li><strong>Importar Boletos</strong> — você escolhe uma pasta qualquer do seu computador; o sistema casa pelo padrão de nome <code>Boleto_X_&lt;CPF com 14 dígitos&gt;.pdf</code> contra os registros que já têm CPF na grid.</li>
                    </ul>
                </div>
            </div>

            <div class="ce-ajuda-item">
                <span class="material-symbols-outlined" style="color:#25d366">link</span>
                <div>
                    <strong>Link de WhatsApp / link do PDF</strong>
                    <p>Assim que um contrato tem PDF + validade definidos, o link (coluna <strong>Link WhatsApp</strong>)
                    é gerado automaticamente — não precisa configurar nada à parte. É o mesmo link usado
                    em <code>{link_pdf}</code> nos templates de e-mail.</p>
                </div>
            </div>

            <div class="ce-ajuda-item">
                <span class="material-symbols-outlined" style="color:#d97706">event_busy</span>
                <div>
                    <strong>Data de validade / expiração do link</strong>
                    <p>Obrigatória sempre que um PDF é vinculado. Depois dessa data, o link retorna
                    <strong>HTTP 410</strong> (acesso bloqueado) — o arquivo continua salvo, só o link público para de funcionar.</p>
                </div>
            </div>

            <div class="ce-ajuda-item">
                <span class="material-symbols-outlined" style="color:#92400e">lock_clock</span>
                <div>
                    <strong>Retenção após o envio (2ª carga)</strong>
                    <p>Quando um contrato com boleto vinculado é enviado com sucesso (e-mail ou WhatsApp), ele fica
                    <strong>retido até a data de validade do link</strong> — não entra de novo em nenhum envio em lote
                    nem é sobrescrito por "Vincular PDFs"/"Importar Boletos" nesse período. Depois que a validade
                    passa, o registro volta sozinho para a fila normal (sem precisar de nenhuma ação manual).
                    Use o filtro <strong>Retenção</strong> na toolbar para ver quem está retido agora.</p>
                </div>
            </div>

            <div class="ce-ajuda-item">
                <span class="material-symbols-outlined" style="color:#16a34a">task_alt</span>
                <div>
                    <strong>Status de envio</strong>
                    <p><strong>Pendente</strong> — ainda não foi enviado. <strong>Enviado</strong> — e-mail confirmado
                    pelo servidor de saída. <strong>Erro</strong> — falha no envio (ver observação do registro).</p>
                </div>
            </div>

            <div class="ce-ajuda-item">
                <span class="material-symbols-outlined" style="color:#7c3aed">filter_alt</span>
                <div>
                    <strong>Filtros disponíveis na toolbar</strong>
                    <p>Status, tipo de protocolo (0015 / Fiducial / outros), boleto vinculado (com/sem),
                    canal de envio (WhatsApp/E-mail) e retenção — todos combináveis com a busca por nome/contrato/e-mail.</p>
                </div>
            </div>

        </div>
        <div class="modal-footer" style="display:flex;justify-content:flex-end;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalAjudaContratosFechar" style="font-size:.875rem;padding:.45rem 1rem">Fechar</button>
        </div>
    </div>
</div>

<!-- Modal: padronizar campos -->
<div class="modal" id="ceModalPadronizar" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:460px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">auto_fix_high</span>
                <h3>Padronizar campos</h3>
            </div>
            <button class="modal-close" id="ceModalPadronizarClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body" style="padding:1.25rem">
            <p style="font-size:.875rem;color:var(--text-muted,#6b7280);margin:0 0 1.1rem">
                Aplica formatação a <strong>todos os registros</strong>. Apenas valores com formato reconhecível são alterados — os demais ficam intactos.
            </p>
            <div style="display:flex;flex-direction:column;gap:.65rem">
                <label style="display:flex;align-items:center;gap:.65rem;cursor:pointer;padding:.6rem .75rem;border:1px solid #e5e7eb;border-radius:8px;font-size:.875rem">
                    <input type="checkbox" id="ceOpNomeMaiusculo" value="nome_maiusculo" style="width:16px;height:16px;accent-color:#7c3aed">
                    <span class="material-symbols-outlined" style="font-size:18px;color:#7c3aed">person</span>
                    <span><strong>Nome</strong> — converter para MAIÚSCULAS</span>
                </label>
                <label style="display:flex;align-items:center;gap:.65rem;cursor:pointer;padding:.6rem .75rem;border:1px solid #e5e7eb;border-radius:8px;font-size:.875rem">
                    <input type="checkbox" id="ceOpCpfMascara" value="cpf_mascara" style="width:16px;height:16px;accent-color:#7c3aed">
                    <span class="material-symbols-outlined" style="font-size:18px;color:#7c3aed">badge</span>
                    <span><strong>CPF</strong> — aplicar máscara <code>000.000.000-00</code></span>
                </label>
                <label style="display:flex;align-items:center;gap:.65rem;cursor:pointer;padding:.6rem .75rem;border:1px solid #e5e7eb;border-radius:8px;font-size:.875rem">
                    <input type="checkbox" id="ceOpEmailMinusculo" value="email_minusculo" style="width:16px;height:16px;accent-color:#7c3aed">
                    <span class="material-symbols-outlined" style="font-size:18px;color:#7c3aed">email</span>
                    <span><strong>E-mail</strong> — converter para minúsculas</span>
                </label>
                <label style="display:flex;align-items:center;gap:.65rem;cursor:pointer;padding:.6rem .75rem;border:1px solid #e5e7eb;border-radius:8px;font-size:.875rem">
                    <input type="checkbox" id="ceOpTelMascara" value="tel_mascara" style="width:16px;height:16px;accent-color:#7c3aed">
                    <span class="material-symbols-outlined" style="font-size:18px;color:#7c3aed">phone</span>
                    <span><strong>Telefones</strong> — aplicar máscara <code>(00) 00000-0000</code></span>
                </label>
                <label style="display:flex;align-items:center;gap:.65rem;cursor:pointer;padding:.6rem .75rem;border:1px solid #e5e7eb;border-radius:8px;font-size:.875rem">
                    <input type="checkbox" id="ceOpTelDeWpp" value="tel_de_wpp" style="width:16px;height:16px;accent-color:#7c3aed">
                    <span class="material-symbols-outlined" style="font-size:18px;color:#25d366">call_merge</span>
                    <span><strong>Telefone</strong> — preencher com WhatsApp quando estiver vazio</span>
                </label>
            </div>
        </div>
        <div class="modal-footer" style="display:flex;justify-content:flex-end;align-items:center;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalPadronizarCancelar" style="min-width:120px;justify-content:center">Cancelar</button>
            <button type="button" class="btn-add-type" id="ceBtnAplicarPadronizar"
                style="background:#7c3aed!important;border-color:#7c3aed!important;min-width:160px;justify-content:center">
                <span class="material-symbols-outlined">auto_fix_high</span>
                Aplicar a todos
            </button>
        </div>
    </div>
</div>

<!-- Modal: seleção avançada por critério -->
<div class="modal" id="ceModalSelecao" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:520px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">rule</span>
                <h3>Seleção avançada</h3>
            </div>
            <button class="modal-close" id="ceModalSelecaoClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body" style="padding:1.25rem">
            <p style="font-size:.875rem;color:var(--text-muted,#6b7280);margin:0 0 1rem">
                Marca ou desmarca registros por critério em <strong>toda a base</strong> (não apenas a página exibida).
            </p>

            <div class="form-row">
                <label for="ceSelCriterio">Critério</label>
                <select id="ceSelCriterio" class="ce-select" style="width:100%">
                    <option value="contrato_prefixo">N° Contrato — prefixo</option>
                    <option value="texto">Texto — qualquer campo (contém, começa, igual…)</option>
                    <option value="comprimento">Comprimento — nº de caracteres de um campo</option>
                    <option value="vazio">Campos vazios</option>
                </select>
            </div>

            <!-- contrato_prefixo -->
            <div class="ce-sel-block" data-sel="contrato_prefixo">
                <div class="form-row">
                    <label for="ceSelPrefOp">Operador</label>
                    <select id="ceSelPrefOp" class="ce-select" style="width:100%">
                        <option value="not_starts">NÃO começa com</option>
                        <option value="starts">Começa com</option>
                    </select>
                </div>
                <div class="form-row">
                    <label for="ceSelPrefValor">Prefixos <small style="font-weight:400;color:var(--text-muted,#6b7280)">(separe por vírgula)</small></label>
                    <input type="text" id="ceSelPrefValor" placeholder="000., 001., 007.">
                </div>
            </div>

            <!-- comprimento (nº de caracteres de qualquer campo) -->
            <div class="ce-sel-block" data-sel="comprimento" style="display:none">
                <div class="form-row">
                    <label for="ceSelLenCampo">Campo</label>
                    <select id="ceSelLenCampo" class="ce-select ce-campo-opts" style="width:100%"></select>
                </div>
                <div class="form-row">
                    <label for="ceSelLenOp">Operador</label>
                    <select id="ceSelLenOp" class="ce-select" style="width:100%">
                        <option value="ne">≠ (diferente de)</option>
                        <option value="eq">= (igual a)</option>
                        <option value="gt">&gt; (maior que)</option>
                        <option value="lt">&lt; (menor que)</option>
                    </select>
                </div>
                <div class="form-row">
                    <label for="ceSelLenValor">Nº de caracteres</label>
                    <input type="number" id="ceSelLenValor" min="0" placeholder="16">
                </div>
            </div>

            <!-- texto -->
            <div class="ce-sel-block" data-sel="texto" style="display:none">
                <div class="form-row">
                    <label for="ceSelTxtCampo">Campo</label>
                    <select id="ceSelTxtCampo" class="ce-select ce-campo-opts" style="width:100%"></select>
                </div>
                <div class="form-row">
                    <label for="ceSelTxtCond">Condição</label>
                    <select id="ceSelTxtCond" class="ce-select" style="width:100%">
                        <option value="contains">Contém</option>
                        <option value="not_contains">Não contém</option>
                        <option value="starts">Começa com</option>
                        <option value="not_starts">Não começa com</option>
                        <option value="ends">Termina com</option>
                        <option value="not_ends">Não termina com</option>
                        <option value="equals">Igual a</option>
                        <option value="diff">Diferente de</option>
                        <option value="empty">Vazio</option>
                        <option value="filled">Preenchido</option>
                    </select>
                </div>
                <div class="form-row" id="ceSelTxtValorRow">
                    <label for="ceSelTxtValor">Valor</label>
                    <input type="text" id="ceSelTxtValor" placeholder="Texto a comparar">
                </div>
            </div>

            <!-- vazio -->
            <div class="ce-sel-block" data-sel="vazio" style="display:none">
                <div class="form-row">
                    <label for="ceSelVazioQual">Registros sem…</label>
                    <select id="ceSelVazioQual" class="ce-select" style="width:100%">
                        <option value="email">Sem e-mail (principal e secundário)</option>
                        <option value="whatsapp">Sem WhatsApp</option>
                        <option value="pdf">Sem PDF vinculado</option>
                    </select>
                </div>
            </div>

            <div id="ceSelResumo" style="font-size:.85rem;color:var(--text-muted,#6b7280);margin-top:.5rem;min-height:1.2em"></div>
        </div>
        <div class="modal-footer" style="display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalSelecaoCancelar" style="margin-right:auto;min-width:120px;justify-content:center">Fechar</button>
            <button type="button" class="btn-add-type" id="ceSelBtnDesmarcar" title="Desmarcar os registros correspondentes"
                style="min-width:120px;justify-content:center">
                <span class="material-symbols-outlined">indeterminate_check_box</span>
                Desmarcar
            </button>
            <button type="button" class="btn-add-type" id="ceSelBtnMarcar" title="Marcar os registros correspondentes"
                style="min-width:120px;justify-content:center">
                <span class="material-symbols-outlined">check_box</span>
                Marcar
            </button>
        </div>
    </div>
</div>

<!-- MODAL: Selecionar template para envio -->
<div class="modal-backdrop" id="ceModalEnvioBackdrop"></div>
<div class="modal" id="ceModalEnvio" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">send</span>
                <h3>Enviar e-mail em lote</h3>
            </div>
            <button class="modal-close" id="ceModalEnvioClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body">
            <p style="margin-bottom:1rem">Selecione o template para <strong><span id="ceEnvioCount">0</span> contato(s)</strong>.</p>
            <div class="form-row">
                <label for="ceSelectTemplate">Template de e-mail</label>
                <select id="ceSelectTemplate" class="ce-select" style="width:100%">
                    <option value="">Carregando…</option>
                </select>
            </div>
            <div id="ceTemplatePreview" class="ce-tpl-preview" style="display:none">
                <strong>Assunto:</strong> <span id="cePrevAssunto"></span><br>
                <strong>Arquivo:</strong> <span id="cePrevArquivo"></span>
                <small style="display:block;margin-top:.5rem;color:var(--text-muted,#6b7280)">
                    Variáveis: <code>{nome}</code> <code>{contrato}</code> <code>{protocolo}</code> <code>{whatsapp}</code> <code>{link_confirmacao}</code>
                </small>
            </div>
            <details class="ce-lote-config" style="margin-top:.75rem;border:1px solid #e5e7eb;border-radius:8px;padding:.5rem .75rem">
                <summary style="cursor:pointer;font-size:.8rem;color:var(--text-muted,#6b7280);display:flex;align-items:center;gap:.35rem;list-style:none">
                    <span class="material-symbols-outlined" style="font-size:15px">tune</span>
                    Envio em lotes com pausa entre eles — <strong style="color:#111827">lote de <span id="ceLoteTamanhoLbl">30</span>, pausa de <span id="cePausaLbl">30</span>s</strong>
                </summary>
                <div style="display:flex;gap:1rem;margin-top:.6rem;flex-wrap:wrap">
                    <label style="font-size:.78rem;color:var(--text-muted,#6b7280)">Quantidade por lote
                        <input type="number" id="ceLoteTamanho" min="1" max="200" value="30" class="ce-input-search" style="width:90px;display:block;margin-top:.2rem">
                    </label>
                    <label style="font-size:.78rem;color:var(--text-muted,#6b7280)">Pausa entre lotes (s)
                        <input type="number" id="cePausa" min="0" max="600" value="30" class="ce-input-search" style="width:90px;display:block;margin-top:.2rem">
                    </label>
                    <button type="button" class="btn-secondary btn-sm" id="ceBtnSalvarLoteConfig" style="align-self:flex-end">
                        <span class="material-symbols-outlined" style="font-size:15px">save</span> Salvar padrão
                    </button>
                </div>
                <p style="font-size:.72rem;color:#9ca3af;margin:.5rem 0 0">Evita bloqueio do provedor de e-mail. Aplica-se também ao envio de Usuários.</p>
            </details>
            <div id="ceEnvioProgresso" style="display:none;margin-top:1rem">
                <div style="height:8px;background:#e5e7eb;border-radius:6px;overflow:hidden">
                    <div id="ceEnvioProgressoBar" style="height:100%;width:0;background:var(--custom-primary,#16a34a);transition:width .3s"></div>
                </div>
                <p id="ceEnvioProgressoTxt" style="font-size:.82rem;color:var(--text-muted,#6b7280);margin:.5rem 0 0;text-align:center"></p>
            </div>
        </div>
        <div class="modal-footer" style="justify-content:flex-end;align-items:center;gap:.5rem;display:flex;padding:1rem 1.5rem;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalEnvioCancelar" style="min-width:120px;justify-content:center">Cancelar</button>
            <button type="button" class="btn-add-type" id="ceBtnConfirmarEnvio" style="min-width:160px;justify-content:center">
                <span class="material-symbols-outlined">send</span>
                Confirmar envio
            </button>
        </div>
    </div>
</div>

<!-- MODAL: Editar contrato (todos os campos) -->
<div class="modal-backdrop" id="ceModalEditBackdrop"></div>
<div class="modal ce-modal-xwide" id="ceModalEdit" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined" id="ceModalEditIcon">edit</span>
                <h3 id="ceModalEditTitle">Editar registro</h3>
            </div>
            <button class="modal-close" id="ceModalEditClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body" style="max-height:70vh;overflow-y:auto">
            <input type="hidden" id="ceEditId">
            <div class="ce-edit-info" id="ceEditInfo"></div>

            <div class="ce-retido-banner" id="ceEditRetidoBanner" style="display:none">
                <span class="material-symbols-outlined">lock_clock</span>
                <div>
                    <strong>Contrato retido</strong>
                    <p id="ceEditRetidoTexto"></p>
                </div>
            </div>

            <fieldset id="ceEditFieldset" style="border:none;padding:0;margin:0">
            <div class="ce-pdf-section">
                <div class="ce-pdf-section-title">
                    <span class="material-symbols-outlined" style="color:#2563eb">badge</span>
                    <strong>Identificação</strong>
                </div>
                <div class="ce-edit-grid">
                    <div class="form-row">
                        <label for="ceEditProtocolo">Protocolo</label>
                        <input type="text" id="ceEditProtocolo" placeholder="0015-2509250000060">
                    </div>
                    <div class="form-row">
                        <label for="ceEditContrato">N° Contrato</label>
                        <input type="text" id="ceEditContrato" placeholder="000.001.0187.000000076-4">
                    </div>
                    <div class="form-row ce-edit-full">
                        <label for="ceEditNome">Nome do Titular</label>
                        <input type="text" id="ceEditNome" placeholder="Nome completo">
                    </div>
                    <div class="form-row">
                        <label for="ceEditAutorizacao">Autorização</label>
                        <select id="ceEditAutorizacao" class="ce-select" style="width:100%">
                            <option value="">—</option>
                            <option value="Sim">Sim</option>
                            <option value="Não">Não</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="ce-pdf-section">
                <div class="ce-pdf-section-title">
                    <span class="material-symbols-outlined" style="color:#16a34a">contact_phone</span>
                    <strong>Contato</strong>
                </div>
                <div class="ce-edit-grid">
                    <div class="form-row">
                        <label>Meio de envio</label>
                        <div class="ce-via-toggles">
                            <label class="ce-via-label">
                                <input type="checkbox" id="ceEditViaWpp">
                                <span class="material-symbols-outlined" style="font-size:16px;color:#166534">phone_iphone</span>
                                WhatsApp
                            </label>
                            <label class="ce-via-label">
                                <input type="checkbox" id="ceEditViaEmail">
                                <span class="material-symbols-outlined" style="font-size:16px;color:#1e40af">email</span>
                                E-mail
                            </label>
                        </div>
                    </div>
                    <div class="form-row">
                        <label for="ceEditWhatsapp">WhatsApp</label>
                        <input type="text" id="ceEditWhatsapp" placeholder="35999999999">
                    </div>
                    <div class="form-row">
                        <label for="ceEditTel">Telefone</label>
                        <input type="text" id="ceEditTel" placeholder="(35) 9999-9999">
                    </div>
                    <div class="form-row">
                        <label for="ceEditTel1">Telefone 1</label>
                        <input type="text" id="ceEditTel1">
                    </div>
                    <div class="form-row">
                        <label for="ceEditTel2">Telefone 2</label>
                        <input type="text" id="ceEditTel2">
                    </div>
                    <div class="form-row">
                        <label for="ceEditEmail">E-mail principal</label>
                        <input type="email" id="ceEditEmail" placeholder="email@exemplo.com">
                    </div>
                    <div class="form-row">
                        <label for="ceEditEmail2">E-mail 2</label>
                        <input type="email" id="ceEditEmail2" placeholder="outro@exemplo.com">
                    </div>
                    <div class="form-row">
                        <label for="ceEditStatusContrato">Status do contrato</label>
                        <input type="text" id="ceEditStatusContrato" maxlength="60" placeholder="Ex.: Ativo, Quitado, Cancelado…">
                    </div>
                </div>
            </div>

            <div class="ce-pdf-section">
                <div class="ce-pdf-section-title">
                    <span class="material-symbols-outlined">picture_as_pdf</span>
                    <strong>PDF / Boleto</strong>
                </div>

                <div class="form-row ce-edit-full">
                    <label for="ceEditArquivoPdf">
                        Arquivo PDF deste contrato
                        <small style="font-weight:400;color:var(--text-muted,#6b7280)">(link será enviado via WhatsApp)</small>
                    </label>
                    <div style="display:flex;gap:.5rem;align-items:center">
                        <select id="ceEditArquivoPdf" class="ce-select" style="flex:1"></select>
                        <label class="btn-secondary" id="ceEditPdfUploadLabel" style="white-space:nowrap;cursor:pointer;padding:.45rem 1rem;font-size:.875rem" title="Enviar novo PDF">
                            <span class="material-symbols-outlined" style="font-size:16px">upload</span>
                            Enviar PDF
                            <input type="file" id="ceEditPdfUpload" accept=".pdf,.docx,.doc" style="display:none">
                        </label>
                    </div>
                    <small id="ceEditPdfUploadStatus" style="color:var(--text-muted,#6b7280);font-size:.78rem"></small>
                </div>

                <!-- Validade do link — aparece ao selecionar PDF -->
                <div class="form-row ce-edit-full" id="ceEditExpRow" style="display:none">
                    <label for="ceEditLinkExp">
                        <span class="material-symbols-outlined" style="font-size:15px;vertical-align:middle;color:#d97706">event</span>
                        Data de validade do link <span class="modal-form-required" title="Obrigatório com PDF vinculado">*</span>
                        <small style="font-weight:400;color:var(--text-muted,#6b7280)">O link para WhatsApp expira automaticamente nesta data</small>
                    </label>
                    <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
                        <input type="date" id="ceEditLinkExp" required style="max-width:200px">
                        <small style="color:#d97706;font-size:.78rem">
                            <span class="material-symbols-outlined" style="font-size:13px;vertical-align:middle">lock</span>
                            Após esta data: HTTP 410 — acesso bloqueado
                        </small>
                    </div>
                </div>

                <!-- Link WhatsApp gerado automaticamente -->
                <div class="form-row ce-edit-full" id="ceEditLinkBox" style="display:none">
                    <label>
                        <span class="material-symbols-outlined" style="font-size:15px;vertical-align:middle;color:#25d366">link</span>
                        Link de acesso ao PDF
                    </label>
                    <div style="display:flex;gap:.5rem;align-items:center">
                        <input type="text" id="ceEditLinkUrl" readonly style="flex:1;font-size:.78rem;background:#f0fdf4">
                        <button type="button" class="btn-secondary" id="ceBtnCopiarEditLink" title="Copiar para WhatsApp">
                            <span class="material-symbols-outlined" style="font-size:15px">content_copy</span>
                            Copiar
                        </button>
                        <a id="ceEditLinkAbre" href="#" target="_blank" rel="noopener" class="btn-secondary" title="Abrir PDF">
                            <span class="material-symbols-outlined" style="font-size:15px">open_in_new</span>
                        </a>
                    </div>
                    <small class="ce-link-exp" style="color:#166534;font-size:.75rem;margin-top:.25rem;display:block"></small>
                </div>
            </div>

            <div class="ce-pdf-section">
                <div class="ce-pdf-section-title">
                    <span class="material-symbols-outlined" style="color:#7c3aed">sticky_note_2</span>
                    <strong>Observação</strong>
                </div>
                <div class="form-row ce-edit-full">
                    <textarea id="ceEditObs" rows="2" placeholder="Observação opcional…"></textarea>
                </div>
            </div>
            </fieldset>
        </div>
        <div class="modal-footer" style="justify-content:flex-end;align-items:center;gap:.5rem;display:flex;padding:1rem 1.5rem;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalEditCancelar" style="min-width:120px;justify-content:center">Cancelar</button>
            <button type="button" class="btn-add-type" id="ceBtnSalvarEdit" style="min-width:140px;justify-content:center">
                <span class="material-symbols-outlined">save</span>
                Salvar
            </button>
        </div>
    </div>
</div>

<!-- MODAL: Template de e-mail (criar/editar) -->
<div class="modal-backdrop" id="ceModalTplBackdrop"></div>
<div class="modal ce-modal-xwide" id="ceModalTpl" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">mail_outline</span>
                <h3 id="ceModalTplTitle">Novo template</h3>
            </div>
            <button class="modal-close" id="ceModalTplClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="ceTplId">
            <div class="form-row">
                <label for="ceTplNome">Nome do template</label>
                <input type="text" id="ceTplNome" placeholder="Ex.: Boleto COHAB Julho 2025" maxlength="100">
            </div>
            <div class="ce-edit-grid">
                <div class="form-row">
                    <label for="ceTplCanal">Canal</label>
                    <select id="ceTplCanal" class="ce-select" style="width:100%">
                        <option value="email">E-mail</option>
                        <option value="whatsapp">WhatsApp</option>
                    </select>
                </div>
                <div class="form-row">
                    <label for="ceTplProtocoloTipo">Tipo de protocolo</label>
                    <select id="ceTplProtocoloTipo" class="ce-select" style="width:100%">
                        <option value="">Qualquer um</option>
                        <option value="0015">Protocolo 0015</option>
                        <option value="fiducial">Fiducial</option>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <label for="ceTplAssunto">Assunto do e-mail</label>
                <input type="text" id="ceTplAssunto" placeholder="Ex.: Seu boleto COHAB — {nome}" maxlength="200">
            </div>

            <!-- Vínculo com arquivo PDF -->
            <div class="ce-pdf-section">
                <div class="ce-pdf-section-title">
                    <span class="material-symbols-outlined">picture_as_pdf</span>
                    <strong>Arquivo PDF / Documento anexado</strong>
                </div>

                <div class="ce-modo-toggle">
                    <label class="ce-modo-opt">
                        <input type="radio" name="ceTplAnexoModo" id="ceTplAnexoModoFixo" value="fixo" checked>
                        <div>
                            <strong>Arquivo fixo</strong>
                            <small>Mesmo anexo para todos os destinatários deste envio</small>
                        </div>
                    </label>
                    <label class="ce-modo-opt">
                        <input type="radio" name="ceTplAnexoModo" id="ceTplAnexoModoContrato" value="contrato">
                        <div>
                            <strong>PDF já vinculado a cada contrato</strong>
                            <small>Usa o boleto individual de cada destinatário (o mesmo da grid). Contratos sem PDF não recebem anexo.</small>
                        </div>
                    </label>
                </div>

                <div id="ceTplAnexoFixoBlock">
                    <!-- Upload de novo arquivo -->
                    <div class="ce-pdf-upload-row">
                        <label class="btn-secondary ce-upload-btn" style="font-size:0.875rem;padding:0.45rem 1rem">
                            <span class="material-symbols-outlined" style="font-size:16px">upload</span>
                            Enviar arquivo
                            <input type="file" id="ceTplArquivoUpload" accept=".pdf,.docx,.doc,.xlsx,.xls,.txt" style="display:none">
                        </label>
                        <span id="ceTplUploadStatus" class="ce-upload-status"></span>
                    </div>

                    <!-- Selecionar arquivo já existente na pasta -->
                    <div class="form-row" style="margin-top:.75rem">
                        <label for="ceTplArquivo">
                            Ou selecionar arquivo já enviado
                            <span class="ce-refresh-anexos" id="ceBtnRefreshAnexos" title="Recarregar lista">&#8635;</span>
                        </label>
                        <select id="ceTplArquivo" class="ce-select" style="width:100%">
                            <option value="">Sem anexo</option>
                        </select>
                    </div>

                    <!-- Preview do arquivo vinculado -->
                    <div id="cePdfVinculadoPreview" class="ce-pdf-vinculado" style="display:none">
                        <span class="material-symbols-outlined" style="color:#ef4444;font-size:20px">picture_as_pdf</span>
                        <span id="cePdfVinculadoNome"></span>
                        <button type="button" class="ce-pdf-remover" id="ceBtnRemoverPdf" title="Remover vínculo">
                            <span class="material-symbols-outlined" style="font-size:16px">close</span>
                        </button>
                    </div>
                    <small style="color:var(--text-muted,#6b7280);font-size:0.78rem">
                        Arquivos ficam em <code>includes/docs/contratos_anexos/</code>. Formatos aceitos: PDF, DOCX, XLSX, TXT.
                    </small>
                </div>

                <!-- Link de acesso gerado automaticamente (arquivo fixo) -->
                <div id="ceLinkPdfBox" class="ce-link-pdf-box" style="display:none">
                    <div class="ce-link-pdf-header">
                        <span class="material-symbols-outlined" style="font-size:18px;color:#2563eb">link</span>
                        <strong>Link de acesso ao PDF</strong>
                        <small>(use <code>{link_pdf}</code> no corpo do e-mail)</small>
                    </div>
                    <div class="ce-link-pdf-row">
                        <input type="text" id="ceLinkPdfUrl" class="ce-input-search" readonly style="flex:1;font-size:0.78rem">
                        <button type="button" class="btn-secondary" id="ceBtnCopiarLink" style="white-space:nowrap">
                            <span class="material-symbols-outlined" style="font-size:15px">content_copy</span>
                            Copiar
                        </button>
                    </div>
                    <small class="ce-link-exp" style="color:#166534;font-size:.75rem;margin-top:.25rem;display:block"></small>
                </div>
            </div>

            <!-- Link externo alternativo -->
            <div class="ce-pdf-section">
                <div class="ce-pdf-section-title">
                    <span class="material-symbols-outlined" style="color:#7c3aed">open_in_new</span>
                    <strong>Link no corpo do e-mail</strong>
                </div>

                <div class="ce-modo-toggle">
                    <label class="ce-modo-opt">
                        <input type="radio" name="ceTplLinkModo" id="ceTplLinkModoFixo" value="fixo" checked>
                        <div>
                            <strong>URL fixa (opcional)</strong>
                            <small>Ex.: Google Drive, portal. Sobrepõe o link gerado em <code>{link_pdf}</code>.</small>
                        </div>
                    </label>
                    <label class="ce-modo-opt">
                        <input type="radio" name="ceTplLinkModo" id="ceTplLinkModoContrato" value="contrato">
                        <div>
                            <strong>Link já vinculado ao contrato</strong>
                            <small>O mesmo link usado para envio via WhatsApp (boleto individual de cada destinatário)</small>
                        </div>
                    </label>
                </div>

                <div id="ceTplLinkFixoBlock" class="form-row" style="margin-top:.5rem">
                    <input type="url" id="ceTplLinkExterno" placeholder="https://drive.google.com/file/..." style="width:100%">
                    <small style="font-weight:400;color:var(--text-muted,#6b7280)">Usa <code>{link_externo}</code> no corpo.</small>
                </div>
            </div>

            <div class="form-row">
                <label for="ceTplCorpo">Corpo do e-mail (HTML)</label>
                <div class="ce-var-list">
                    <span class="ce-var-tag" data-var="{nome}">{nome}</span>
                    <span class="ce-var-tag" data-var="{cpf}">{cpf}</span>
                    <span class="ce-var-tag" data-var="{email}">{email}</span>
                    <span class="ce-var-tag" data-var="{telefone}">{telefone}</span>
                    <span class="ce-var-tag" data-var="{whatsapp}">{whatsapp}</span>
                    <span class="ce-var-tag" data-var="{contrato}">{contrato}</span>
                    <span class="ce-var-tag" data-var="{protocolo}">{protocolo}</span>
                    <span class="ce-var-tag" data-var="{link_pdf}">{link_pdf}</span>
                    <span class="ce-var-tag" data-var="{link_externo}">{link_externo}</span>
                    <span class="ce-var-tag" data-var="{link_confirmacao}">{link_confirmacao}</span>
                </div>
                <textarea id="ceTplCorpo" rows="16" placeholder="<p>Prezado(a) {nome},</p>&#10;<p>Segue em anexo o boleto referente ao contrato {contrato}.</p>" style="font-family:monospace;font-size:0.82rem"></textarea>
            </div>
        </div>
        <div class="modal-footer" style="justify-content:flex-end;align-items:center;gap:.5rem;display:flex;padding:1rem 1.5rem;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalTplCancelar" style="min-width:120px;justify-content:center">Cancelar</button>
            <button type="button" class="btn-add-type" id="ceBtnSalvarTemplate" style="min-width:160px;justify-content:center">
                <span class="material-symbols-outlined">save</span>
                Salvar template
            </button>
        </div>
    </div>
</div>

<!-- Modal: planilha padrão de importação de CPFs -->
<div class="modal" id="ceModalPadraoCpf" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:520px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">badge</span>
                <h3>Planilha padrão — Importar CPFs</h3>
            </div>
            <button class="modal-close" id="ceModalPadraoCpfClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body" style="padding:1.25rem;max-height:65vh;overflow-y:auto">
            <p style="font-size:.875rem;color:var(--text-muted,#6b7280);margin:0 0 1rem">
                Arquivo <strong>.xlsx</strong> com <strong>uma aba</strong>, cabeçalho na <strong>1ª linha</strong>
                e os dados a partir da <strong>2ª linha</strong>. A chave <code>CODEMP|REGIAO|NUCLEO|CONTRATO</code>
                é usada para localizar o contrato correspondente já importado.
            </p>
            <table class="ce-table ce-table--compact" style="width:100%;font-size:.82rem">
                <thead>
                    <tr><th style="width:52px;text-align:center">Coluna</th><th>Campo</th><th>Exemplo</th></tr>
                </thead>
                <tbody>
                    <tr><td style="text-align:center">A</td><td>CODEMP</td><td><small>2</small></td></tr>
                    <tr><td style="text-align:center">B</td><td>REGIAO</td><td><small>6</small></td></tr>
                    <tr><td style="text-align:center">C</td><td>NUCLEO</td><td><small>33</small></td></tr>
                    <tr><td style="text-align:center">D</td><td>CONTRATO</td><td><small>000000008-2</small></td></tr>
                    <tr><td style="text-align:center">E</td><td>DATU_CGC_CPF</td><td><small>12345678901</small></td></tr>
                </tbody>
            </table>
            <p style="font-size:.8rem;color:var(--text-muted,#6b7280);margin:1rem 0 0">
                <span class="material-symbols-outlined" style="font-size:15px;vertical-align:-3px;color:#d97706">warning</span>
                Contratos sem correspondência aparecem em "Não encontrados" no resultado — nada é apagado.
            </p>
        </div>
        <div class="modal-footer" style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalPadraoCpfFechar" style="min-width:120px;justify-content:center">Fechar</button>
            <a href="includes/api/contratos/modelo_cpf.php" download class="btn-add-type" data-no-loader
               style="min-width:120px;justify-content:center;text-decoration:none">
                <span class="material-symbols-outlined">download</span>
                Baixar modelo .xlsx
            </a>
        </div>
    </div>
</div>

<!-- Modal: upload planilha CPFs -->
<div class="modal" id="ceModalCpfUpload" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:480px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">badge</span>
                <h3>Importar CPFs</h3>
            </div>
            <button class="modal-close" id="ceModalCpfUploadClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body" style="padding:1.25rem">
            <p style="font-size:.875rem;color:var(--text-muted,#6b7280);margin:0 0 1rem">
                Planilha XLSX com colunas: <strong>CODEMP · REGIAO · NUCLEO · CONTRATO · DATU_CGC_CPF</strong>
            </p>
            <label class="fu-card fu-card--blue" id="ceCpfUploadCard" style="cursor:pointer;display:flex;align-items:center;gap:.75rem;border:2px dashed #93c5fd;border-radius:8px;padding:1rem 1.25rem;background:#eff6ff">
                <span class="material-symbols-outlined" style="font-size:2rem;color:#3b82f6">upload_file</span>
                <span>
                    <strong style="display:block;font-size:.9rem;color:#1e40af">Selecionar arquivo .xlsx</strong>
                    <small id="ceCpfFileName" style="color:#6b7280">Nenhum arquivo selecionado</small>
                </span>
                <input type="file" id="ceCpfFileInput" accept=".xlsx" style="display:none">
            </label>
        </div>
        <div class="modal-footer" style="display:flex;justify-content:flex-end;align-items:center;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalCpfUploadCancelar" style="min-width:120px;justify-content:center">Cancelar</button>
            <button type="button" class="btn-add-type" id="ceBtnEnviarCpf" disabled style="min-width:140px;justify-content:center">
                <span class="material-symbols-outlined">upload</span>
                Importar
            </button>
        </div>
    </div>
</div>

<!-- Modal: resultado de importação CPFs -->
<div class="modal" id="ceModalCpfResult" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:520px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">badge</span>
                <h3>Resultado — Importação CPFs</h3>
            </div>
            <button class="modal-close" id="ceModalCpfResultClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body" style="padding:1.25rem;max-height:460px;overflow-y:auto">
            <div id="ceCpfResultLoading" style="display:flex;flex-direction:column;align-items:center;gap:.75rem;padding:1.5rem 0;color:var(--text-muted,#6b7280)">
                <span class="material-symbols-outlined ce-spin" style="font-size:2.2rem;color:var(--custom-primary,#22c55e)">autorenew</span>
                <span id="ceCpfResultLoadingMsg" style="font-size:.9rem">Analisando planilha…</span>
                <div style="width:100%;background:#e5e7eb;border-radius:999px;height:10px;overflow:hidden">
                    <div id="ceCpfProgressoBar" style="background:var(--custom-gradient);height:100%;width:0%;transition:width .2s"></div>
                </div>
                <p id="ceCpfProgressoTexto" style="font-size:.78rem;color:var(--text-muted,#6b7280);margin:0">0 / 0</p>
            </div>
            <div id="ceCpfResult" style="display:none"></div>
        </div>
        <div class="modal-footer" style="display:flex;justify-content:flex-end;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalCpfResultFechar" style="min-width:120px;justify-content:center">Fechar</button>
        </div>
    </div>
</div>

<!-- Modal: anexar PDF a um contrato específico (exige CPF já cadastrado) -->
<div class="modal-backdrop" id="ceModalAnexarBackdrop"></div>
<div class="modal" id="ceModalAnexar" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:460px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">picture_as_pdf</span>
                <h3>Anexar PDF ao contrato</h3>
            </div>
            <button class="modal-close" id="ceModalAnexarClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body" style="padding:1.25rem">
            <input type="hidden" id="ceAnexarId">
            <div class="ce-edit-info" id="ceAnexarInfo" style="margin-bottom:1rem"></div>

            <label class="fu-card fu-card--blue" id="ceAnexarUploadCard" style="cursor:pointer;display:flex;align-items:center;gap:.75rem;border:2px dashed #93c5fd;border-radius:8px;padding:1rem 1.25rem;background:#eff6ff">
                <span class="material-symbols-outlined" style="font-size:2rem;color:#3b82f6">upload_file</span>
                <span>
                    <strong style="display:block;font-size:.9rem;color:#1e40af">Selecionar arquivo .pdf</strong>
                    <small id="ceAnexarFileName" style="color:#6b7280">Nenhum arquivo selecionado</small>
                </span>
                <input type="file" id="ceAnexarFileInput" accept=".pdf" style="display:none">
            </label>

            <div class="form-row" style="margin-top:1rem">
                <label for="ceAnexarValidade">
                    Validade do link <span class="modal-form-required">*</span>
                    <small style="font-weight:400;color:var(--text-muted,#6b7280)">O link para WhatsApp/e-mail expira automaticamente nesta data</small>
                </label>
                <input type="date" id="ceAnexarValidade" required style="max-width:200px">
            </div>
        </div>
        <div class="modal-footer" style="display:flex;justify-content:flex-end;align-items:center;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalAnexarCancelar" style="min-width:120px;justify-content:center">Cancelar</button>
            <button type="button" class="btn-add-type" id="ceBtnAnexarConfirmar" disabled style="min-width:140px;justify-content:center">
                <span class="material-symbols-outlined">save</span>
                Anexar PDF
            </button>
        </div>
    </div>
</div>

<!-- Modal: resultado de vinculação automática de PDFs -->
<div class="modal" id="ceModalVincular" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:720px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">link</span>
                <h3>Vinculação automática de PDFs</h3>
            </div>
            <button class="modal-close" id="ceModalVincularClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body" id="ceModalVincularBody" style="padding:1.25rem;max-height:460px;overflow-y:auto">

            <!-- Estado 1: formulário — validade é obrigatória para todo PDF vinculado -->
            <div id="ceVincularForm">
                <p style="font-size:.85rem;color:var(--text-muted,#6b7280);margin:0 0 1rem">
                    Todo PDF vinculado precisa de uma <strong>data de validade</strong> para o link de acesso.
                    Essa data é aplicada a <strong>todos os PDFs vinculados nesta execução</strong>
                    (ex.: data limite até quando os boletos deste lote podem ser pagos).
                </p>
                <div class="form-row">
                    <label for="ceVincularDataValidade">
                        Validade dos links deste lote <span class="modal-form-required">*</span>
                    </label>
                    <input type="date" id="ceVincularDataValidade" required style="max-width:200px">
                </div>
            </div>

            <div id="ceVincularLoading" style="display:none;flex-direction:column;align-items:center;gap:1rem;padding:1.5rem 0;color:var(--text-muted,#6b7280)">
                <span class="material-symbols-outlined ce-spin" style="font-size:2.5rem;color:var(--custom-primary,#22c55e)">autorenew</span>
                <span style="font-size:.9rem">Escaneando pasta e vinculando arquivos…</span>
            </div>
            <div id="ceVincularResult" style="display:none"></div>
        </div>
        <div class="modal-footer" id="ceModalVincularFooter" style="display:flex;flex-wrap:wrap;justify-content:flex-end;align-items:center;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
            <button type="button" class="btn-secondary" id="ceModalVincularFechar" style="min-width:100px;justify-content:center">Fechar</button>
            <button type="button" class="btn-add-type" id="ceBtnVincularIniciar" style="min-width:140px;justify-content:center">
                <span class="material-symbols-outlined">link</span>
                Vincular PDFs
            </button>
            <button type="button" class="btn-add-type" id="ceBtnVincularRelatorio" style="display:none;min-width:140px;justify-content:center">
                <span class="material-symbols-outlined">download</span>
                Baixar relatório
            </button>
            <button type="button" class="btn-add-type" id="ceBtnLimparNaoEncontrados" title="Remove da pasta de importação os PDFs sem contrato correspondente"
                style="display:none;min-width:180px;justify-content:center;background:#ef4444!important;border-color:#ef4444!important">
                <span class="material-symbols-outlined">delete_sweep</span>
                Remover sem correspondência
            </button>
        </div>
    </div>
</div>

<!-- Modal: Importar Boletos (pasta local + matching client-side por CPF) -->
<div class="modal-backdrop" id="ceModalImportarBoletosBackdrop"></div>
<div class="modal" id="ceModalImportarBoletos" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:820px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">drive_folder_upload</span>
                <h3>Importar Boletos</h3>
            </div>
            <button class="modal-close" id="ceModalImportarBoletosClose" type="button">
                <span class="material-symbols-outlined" style="color:#fff">close</span>
            </button>
        </div>
        <div class="modal-body" id="ceImpBoletosBody" style="padding:1.25rem;max-height:520px;overflow-y:auto">

            <!-- Estado 1: escolher pasta + validade -->
            <div id="ceImpBoletosForm">
                <p style="font-size:.85rem;color:var(--text-muted,#6b7280);margin:0 0 1rem">
                    Escolha uma pasta do seu computador. O sistema procura, para cada um dos registros do grid
                    que já têm CPF cadastrado, um arquivo no padrão <code>Boleto_X_&lt;CPF com 14 dígitos&gt;.pdf</code>.
                    Sem correspondência, o registro é ignorado — nada é enviado ao servidor além do que bater.
                </p>
                <div class="form-row">
                    <label for="ceImpBoletosValidade">
                        Validade dos links deste lote <span class="modal-form-required">*</span>
                    </label>
                    <input type="date" id="ceImpBoletosValidade" required style="max-width:200px">
                </div>
                <label class="fu-card fu-card--blue" id="ceImpBoletosPastaCard" style="cursor:pointer;display:flex;align-items:center;gap:.75rem;border:2px dashed #93c5fd;border-radius:8px;padding:1rem 1.25rem;background:#eff6ff;margin-top:.75rem">
                    <span class="material-symbols-outlined" style="font-size:2rem;color:#3b82f6">folder_open</span>
                    <span>
                        <strong style="display:block;font-size:.9rem;color:#1e40af">Selecionar pasta</strong>
                        <small id="ceImpBoletosPastaNome" style="color:#6b7280">Nenhuma pasta selecionada</small>
                    </span>
                    <input type="file" id="ceImpBoletosInput" webkitdirectory multiple style="display:none">
                </label>
            </div>

            <!-- Estado 2: analisando -->
            <div id="ceImpBoletosAnalisando" style="display:none;flex-direction:column;align-items:center;gap:1rem;padding:1.5rem 0;color:var(--text-muted,#6b7280)">
                <span class="material-symbols-outlined ce-spin" style="font-size:2.5rem;color:var(--custom-primary,#22c55e)">autorenew</span>
                <span style="font-size:.9rem">Comparando arquivos da pasta com os registros do grid…</span>
            </div>

            <!-- Estado 3: confirmação -->
            <div id="ceImpBoletosConfirmacao" style="display:none">
                <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.6rem;margin-bottom:1.1rem">
                    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:.65rem .75rem;text-align:center">
                        <div id="ceImpBoletosNovos" style="font-size:1.5rem;font-weight:600;color:#166534">0</div>
                        <div style="font-size:.72rem;color:#15803d;margin-top:2px">Novos</div>
                    </div>
                    <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:.65rem .75rem;text-align:center">
                        <div id="ceImpBoletosSubstituicoes" style="font-size:1.5rem;font-weight:600;color:#92400e">0</div>
                        <div style="font-size:.72rem;color:#b45309;margin-top:2px">Substituições</div>
                    </div>
                    <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:.65rem .75rem;text-align:center">
                        <div id="ceImpBoletosSemCorrespondencia" style="font-size:1.5rem;font-weight:600;color:#9ca3af">0</div>
                        <div style="font-size:.72rem;color:#6b7280;margin-top:2px">Sem correspondência</div>
                    </div>
                </div>
                <details id="ceImpBoletosSubstDetalhes" style="margin-bottom:.75rem">
                    <summary style="cursor:pointer;font-size:.85rem;font-weight:600;color:#92400e;display:flex;align-items:center;gap:5px;list-style:none;padding:.4rem 0">
                        <span class="material-symbols-outlined" style="font-size:16px">warning</span>
                        Ver quais registros terão o PDF substituído
                    </summary>
                    <div id="ceImpBoletosSubstLista" style="font-size:.8rem;max-height:200px;overflow-y:auto"></div>
                </details>
                <p style="font-size:.82rem;color:var(--text-muted,#6b7280);margin:0">
                    Confirme para enviar apenas os <strong id="ceImpBoletosTotalEnviar">0</strong> arquivo(s) encontrado(s).
                </p>
            </div>

            <!-- Estado 4: enviando (progresso) -->
            <div id="ceImpBoletosEnviando" style="display:none">
                <p style="font-size:.85rem;color:var(--text-muted,#6b7280);margin:0 0 .75rem">Enviando arquivos em lotes…</p>
                <div style="background:#e5e7eb;border-radius:999px;height:10px;overflow:hidden">
                    <div id="ceImpBoletosProgressoBar" style="background:var(--custom-gradient);height:100%;width:0%;transition:width .2s"></div>
                </div>
                <p id="ceImpBoletosProgressoTexto" style="font-size:.78rem;color:var(--text-muted,#6b7280);margin:.5rem 0 0;text-align:center">0 / 0</p>
            </div>

            <!-- Estado 5: resultado -->
            <div id="ceImpBoletosResultado" style="display:none"></div>
        </div>
        <div class="modal-footer" style="display:flex;justify-content:flex-end;align-items:center;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
            <button type="button" class="btn-secondary" id="ceImpBoletosFechar" style="font-size:.875rem;padding:.45rem 1rem">Fechar</button>
            <button type="button" class="btn-add-type" id="ceBtnImpBoletosAnalisar" disabled title="Informe a validade dos links antes de analisar a pasta" style="font-size:.875rem;padding:.45rem 1rem">
                <span class="material-symbols-outlined" style="font-size:18px">manage_search</span>
                Analisar pasta
            </button>
            <button type="button" class="btn-add-type" id="ceBtnImpBoletosConfirmar" style="display:none;font-size:.875rem;padding:.45rem 1rem">
                <span class="material-symbols-outlined" style="font-size:18px">cloud_upload</span>
                Confirmar importação
            </button>
        </div>
    </div>
</div>

<!-- Modal: Restaurar backup da tabela whatsapp_contratos -->
<div class="modal-backdrop" id="ceModalRestaurarBackdrop"></div>
<div class="modal" id="ceModalRestaurar" role="dialog" aria-modal="true" style="background:transparent">
    <div class="modal-card" style="width:100%;max-width:520px;padding:0;overflow:hidden">
        <div class="modal-header" style="background:var(--custom-gradient)">
            <div class="modal-title" style="color:#fff">
                <span class="material-symbols-outlined">history</span>
                <h3>Restaurar backup</h3>
            </div>
            <button class="modal-close" id="ceModalRestaurarClose" type="button">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <div class="modal-body" style="padding:1.25rem;max-height:60vh;overflow-y:auto">
            <p style="font-size:.85rem;color:var(--text-muted,#6b7280);margin:0 0 .75rem">
                O estado atual será salvo automaticamente antes da substituição.
            </p>

            <div style="border:1px dashed var(--line,#cbd5e1);border-radius:var(--ui-radius-md,8px);padding:1rem;margin-bottom:1rem;background:var(--bg-subtle,#f8fafc)">
                <div style="font-size:.85rem;font-weight:600;color:var(--text,#334155)">Carregar arquivo externo (.sql)</div>
                <div style="font-size:.78rem;color:var(--text-muted,#64748b);margin-bottom:.6rem">Selecione um snapshot salvo no seu computador.</div>
                <div style="display:flex;align-items:center;gap:.6rem;flex-wrap:wrap">
                    <label style="display:inline-flex;align-items:center;gap:.4rem;margin:0;cursor:pointer;flex:none;background:var(--custom-gradient);color:#fff;font-size:.82rem;font-weight:600;padding:.45rem .9rem;border-radius:var(--ui-radius-md,8px);white-space:nowrap">
                        <span class="material-symbols-outlined" style="font-size:16px">folder_open</span>
                        Escolher arquivo
                        <input type="file" id="ceRestaurarArquivo" accept=".sql" style="display:none">
                    </label>
                    <span id="ceRestaurarArquivoNome" style="font-size:.8rem;color:var(--text-muted,#64748b);min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">Nenhum arquivo selecionado</span>
                </div>
                <button type="button" class="btn-secondary btn-sm" id="ceBtnRestaurarUpload" style="margin-top:.75rem;width:100%;justify-content:center" disabled>
                    <span class="material-symbols-outlined" style="font-size:15px">upload_file</span>
                    Restaurar arquivo selecionado
                </button>
            </div>

            <div style="font-size:.75rem;font-weight:600;color:var(--text-muted,#6b7280);text-transform:uppercase;letter-spacing:.03em;margin:0 0 .4rem">Backups no servidor</div>
            <div id="ceRestaurarLista" style="display:flex;flex-direction:column;gap:.4rem">
                <p class="ce-empty" style="text-align:center">Carregando backups…</p>
            </div>
        </div>
        <div class="modal-footer" style="display:flex;justify-content:flex-end;align-items:center;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid var(--line,#e5e7eb);background:#fff">
            <button type="button" class="btn-secondary" id="ceModalRestaurarCancelar" style="font-size:.875rem;padding:.45rem 1rem">Cancelar</button>
        </div>
    </div>
</div>
