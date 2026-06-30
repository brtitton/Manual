// Gestão do Conhecimento - Modo Admin
let articles = [];
let categories = [];
let applications = [];

function appendCsrf(formData) {
    if (window.CSRF_TOKEN) {
        formData.append('csrf_token', window.CSRF_TOKEN);
    }
    return formData;
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, function(char) {
        return {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[char];
    });
}

function switchTab(tab) {
    // Suporta tanto o novo layout (kb-nav-tab / kb-nav-panel) quanto o legado
    document.querySelectorAll('.kb-nav-tab, .admin-kb-tab').forEach(t => {
        t.classList.remove('active');
        t.setAttribute('aria-selected', 'false');
    });
    document.querySelectorAll('.kb-nav-panel, .tab-content').forEach(c => c.classList.remove('active'));

    const trigger = event && event.currentTarget
        ? event.currentTarget
        : document.querySelector(`.kb-nav-tab[aria-controls="tab-${tab}"], .admin-kb-tab[aria-controls="tab-${tab}"]`);
    if (trigger) {
        trigger.classList.add('active');
        trigger.setAttribute('aria-selected', 'true');
    }

    const panel = document.getElementById('tab-' + tab);
    if (panel) {
        panel.classList.add('active');
    }

    if (tab === 'articles') loadArticles();
    if (tab === 'categories') loadCategories();
    if (tab === 'applications') loadApplications();
}

function loadArticles() {
    // No modo admin, buscar TODOS os artigos (incluindo rascunhos e arquivados)
    fetch('includes/api/kb/buscar_artigos.php?limit=1000&include_all_status=1')
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                articles = data.data;
                renderArticlesTable();
                updateStats();
            }
        });
}

function renderArticlesTable() {
    const tbody = document.getElementById('articles-tbody');

    if (!articles || articles.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="6" class="empty-state">
                    <div class="material-icons">article</div>
                    <h3>Nenhum artigo encontrado</h3>
                    <p>Clique em "Novo Artigo" para começar</p>
                </td>
            </tr>
        `;
        return;
    }

    tbody.innerHTML = articles.map(art => {
        // Exibir aplicação > categoria
        const categoryDisplay = art.application_name
            ? `${escapeHtml(art.application_name)} &gt; ${escapeHtml(art.category_name || '-')}`
            : escapeHtml(art.category_name || '-');
        const statusLabel = art.status === 'published' ? 'Publicado' : art.status === 'draft' ? 'Rascunho' : 'Arquivado';
        const statusIcon = art.status === 'published' ? 'check_circle' : art.status === 'draft' ? 'edit_note' : 'inventory_2';

        return `
            <tr>
                <td>
                    <strong>${escapeHtml(art.title)}</strong>
                    ${art.featured ? '<span class="badge badge-featured"><span class="material-icons">star</span>Destaque</span>' : ''}
                </td>
                <td>${categoryDisplay}</td>
                <td><span class="badge badge-${escapeHtml(art.status)}"><span class="material-icons">${statusIcon}</span>${statusLabel}</span></td>
                <td><strong>${art.views || 0}</strong></td>
                <td><span style="color: #059669;">${art.helpful_yes || 0}</span> / <span style="color: #dc2626;">${art.helpful_no || 0}</span></td>
                <td>
                    <button class="action-btn" onclick="editArticle(${art.id})" title="Editar">
                        <span class="material-icons">edit</span>
                    </button>
                    <button class="action-btn" onclick="deleteArticle(${art.id})" title="Deletar">
                        <span class="material-icons">delete</span>
                    </button>
                </td>
            </tr>
        `;
    }).join('');

    updateStats();
}

function loadCategories() {
    fetch('includes/api/kb/gerenciar_categorias.php?action=listar')
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                categories = data.data;
                renderCategoriesTable();
            } else {
                console.error('Erro ao carregar categorias:', data.message);
                showToast('Erro ao carregar categorias: ' + data.message, 'error');
            }
        })
        .catch(err => {
            console.error('Erro na requisição de categorias:', err);
            showToast('Erro na requisição de categorias', 'error');
        });
}

function renderCategoriesTable() {
    const tbody = document.getElementById('categories-tbody');
    console.log('Renderizando categorias:', categories);

    if (!categories || categories.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="5" class="empty-state">
                    <div class="material-icons">category</div>
                    <h3>Nenhuma categoria encontrada</h3>
                    <p>Clique em "Nova Categoria" para começar</p>
                </td>
            </tr>
        `;
        return;
    }

    tbody.innerHTML = categories.map(cat => `
        <tr>
            <td>
                <span class="material-icons" style="font-size: 20px; vertical-align: middle; color: ${escapeHtml(cat.color || '#2f86d3')}; margin-right: 8px;">${escapeHtml(cat.icon || 'folder')}</span>
                <strong>${escapeHtml(cat.name)}</strong>
            </td>
            <td>${escapeHtml(cat.application_name || '-')}</td>
            <td>${escapeHtml(cat.parent_id || '-')}</td>
            <td><span class="badge badge-secondary">${cat.sort_order}</span></td>
            <td>
                <button class="action-btn" onclick="editCategory(${cat.id})" title="Editar">
                    <span class="material-icons">edit</span>
                </button>
                <button class="action-btn" onclick="deleteCategory(${cat.id})" title="Deletar">
                    <span class="material-icons">delete</span>
                </button>
            </td>
        </tr>
    `).join('');

    updateStats();
}

async function openArticleModal(articleId = null) {
    try {
        // Carregar categorias e aplicações PRIMEIRO
        const [appsData, catsData] = await Promise.all([
            fetch('includes/api/kb/listar_aplicacoes.php').then(res => res.json()),
            fetch('includes/api/kb/gerenciar_categorias.php?action=listar').then(res => res.json())
        ]);

        if (appsData.success) {
            applications = appsData.data;
            populateApplicationSelect();
        }

        if (catsData.success) {
            categories = catsData.data;
            populateCategorySelect();
        }

        // DEPOIS de carregar as opções, carregar dados do artigo (se for edição)
        if (articleId) {
            const articleResponse = await fetch(`includes/api/kb/visualizar_artigo.php?id=${articleId}&admin=1`);
            const articleData = await articleResponse.json();

            if (articleData.success) {
                const art = articleData.data;
                document.getElementById('article-modal-title').textContent = 'Editar Artigo';
                document.getElementById('article-id').value = art.id;
                document.getElementById('article-title').value = art.title || '';
                document.getElementById('article-summary').value = art.summary || '';

                // Aguardar TinyMCE estar pronto
                if (tinymce.get('article-content')) {
                    tinymce.get('article-content').setContent(art.content || '');
                }

                document.getElementById('article-tags').value = art.tags ? art.tags.map(t => t.name).join(', ') : '';
                document.getElementById('article-status').value = art.status || 'draft';
                document.getElementById('article-visibility').value = art.visibility || 'public';
                document.getElementById('article-featured').checked = art.featured == 1;

                // Definir categoria (já temos as opções carregadas)
                document.getElementById('article-category').value = art.category_id || '';

                // Mostrar seção de anexos e carregar lista
                renderAttachmentsInModal(art.attachments || []);
                showAttachmentsArea(true);
            } else {
                showToast('Erro ao carregar dados do artigo: ' + (articleData.message || 'Erro desconhecido'), 'error');
                return;
            }
        } else {
            // Novo artigo — ocultar seção de anexos
            document.getElementById('article-modal-title').textContent = 'Novo Artigo';
            document.getElementById('article-form').reset();
            document.getElementById('article-id').value = '';
            showAttachmentsArea(false);
            if (tinymce.get('article-content')) {
                tinymce.get('article-content').setContent('');
            }
        }

        document.getElementById('article-modal').classList.add('active');
    } catch (err) {
        console.error('Erro ao abrir modal de artigo:', err);
        showToast('Erro ao carregar dados do artigo', 'error');
    }
}

function closeArticleModal() {
    document.getElementById('article-modal').classList.remove('active');
}

function populateCategorySelect() {
    const select = document.getElementById('article-category');

    if (!categories || categories.length === 0) {
        select.innerHTML = '<option value="">Nenhuma categoria disponível</option>';
        return;
    }

    // Salvar valor atual antes de recriar as opções
    const currentValue = select.value;

    select.innerHTML = categories.map(cat =>
        `<option value="${cat.id}">${escapeHtml(cat.application_name)} > ${escapeHtml(cat.name)}</option>`
    ).join('');

    // Restaurar valor selecionado se ainda existir
    if (currentValue && select.querySelector(`option[value="${currentValue}"]`)) {
        select.value = currentValue;
    }
}

function populateApplicationSelect() {
    const select = document.getElementById('category-application');
    select.innerHTML = '<option value="">Nenhuma</option>' + applications.map(app =>
        `<option value="${app.id}">${escapeHtml(app.name)}</option>`
    ).join('');
}

function editArticle(id) {
    openArticleModal(id);
}

function deleteArticle(id) {
    const article = articles.find(a => a.id == id);
    const articleTitle = article ? article.title : 'este artigo';

    confirmDialog({
        type: 'danger',
        title: 'Excluir artigo',
        message: `Deseja realmente excluir o artigo "${articleTitle}"?`,
        details: 'Esta ação não poderá ser desfeita. O artigo e todos os seus dados (tags, anexos, feedback) serão removidos permanentemente.',
        confirmText: 'Sim, excluir',
        cancelText: 'Cancelar'
    }).then(confirmed => {
        if (!confirmed) return;

        const formData = new FormData();
        formData.append('id', id);

        fetch('includes/api/kb/deletar_artigo.php', {
            method: 'POST',
            body: appendCsrf(formData)
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                showToast(data.message, 'success');
                loadArticles();
            } else {
                showToast(data.message, 'error');
            }
        })
        .catch(err => {
            console.error('Erro ao deletar artigo:', err);
            showToast('Erro ao processar a requisição', 'error');
        });
    });
}

function openCategoryModal(categoryId = null) {
    // Carregar aplicações e categorias PRIMEIRO
    Promise.all([
        fetch('includes/api/kb/gerenciar_aplicacoes.php?action=listar').then(res => res.json()),
        fetch('includes/api/kb/gerenciar_categorias.php?action=listar').then(res => res.json())
    ]).then(([appsData, catsData]) => {
        if (appsData.success) {
            applications = appsData.data;
            // Popular select de aplicações
            const appSelect = document.getElementById('category-application');
            appSelect.innerHTML = '<option value="">Nenhuma</option>' + applications.map(app =>
                `<option value="${app.id}">${escapeHtml(app.name)}</option>`
            ).join('');
        }

        if (catsData.success) {
            categories = catsData.data;
            // Popular select de categoria pai
            const parentSelect = document.getElementById('category-parent');
            parentSelect.innerHTML = '<option value="">Nenhuma (raiz)</option>' + categories.map(cat =>
                `<option value="${cat.id}">${cat.application_name ? escapeHtml(cat.application_name) + ' > ' : ''}${escapeHtml(cat.name)}</option>`
            ).join('');
        }

        // DEPOIS de carregar as opções, preencher o formulário
        if (categoryId) {
            const cat = categories.find(c => c.id == categoryId);
            if (cat) {
                document.getElementById('category-id').value = cat.id;
                document.getElementById('category-application').value = cat.application_id || '';
                document.getElementById('category-parent').value = cat.parent_id || '';
                document.getElementById('category-name').value = cat.name;
                document.getElementById('category-description').value = cat.description || '';
                document.getElementById('category-icon').value = cat.icon;
                document.getElementById('category-color').value = cat.color;
                document.getElementById('category-sort-order').value = cat.sort_order;
            }
        } else {
            document.getElementById('category-form').reset();
            document.getElementById('category-id').value = '';
        }

        document.getElementById('category-modal').classList.add('active');

        // Reinicializar color picker
        setTimeout(() => {
            if (typeof initColorPicker === 'function') {
                const colorInput = document.getElementById('category-color');
                const existingPicker = colorInput.previousElementSibling;
                if (existingPicker && existingPicker.classList.contains('color-picker-wrapper')) {
                    existingPicker.remove();
                }
                initColorPicker('category-color', categoryId ? (categories.find(c => c.id == categoryId)?.color || '#6b7280') : '#6b7280');
            }
        }, 100);
    }).catch(err => {
        console.error('Erro ao abrir modal de categoria:', err);
        showToast('Erro ao carregar dados da categoria', 'error');
    });
}

function closeCategoryModal() {
    document.getElementById('category-modal').classList.remove('active');
}

function editCategory(id) {
    openCategoryModal(id);
}

function deleteCategory(id) {
    const cat = categories.find(c => c.id == id);
    const catName = cat ? cat.name : 'esta categoria';

    confirmDialog({
        type: 'danger',
        title: 'Excluir categoria',
        message: `Deseja realmente excluir a categoria "${catName}"?`,
        details: 'Esta ação não poderá ser desfeita. Certifique-se de que não há artigos ou subcategorias vinculadas.',
        confirmText: 'Sim, excluir',
        cancelText: 'Cancelar'
    }).then(confirmed => {
        if (!confirmed) return;

        const formData = new FormData();
        formData.append('action', 'deletar');
        formData.append('id', id);

        fetch('includes/api/kb/gerenciar_categorias.php', {
            method: 'POST',
            body: appendCsrf(formData)
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                showToast(data.message, 'success');
                loadCategories();
            } else {
                // Se houver detalhes, mostrar no modal
                if (data.details) {
                    confirmDialog({
                        type: 'warning',
                        title: data.message,
                        message: data.details,
                        confirmText: 'Entendi',
                        cancelText: ''
                    });
                } else {
                    showToast(data.message, 'error');
                }
            }
        })
        .catch(err => {
            console.error('Erro ao deletar categoria:', err);
            showToast('Erro ao processar a requisição', 'error');
        });
    });
}

// =========================================================================
// GERENCIAMENTO DE ANEXOS NO MODAL
// =========================================================================

function showAttachmentsArea(hasId) {
    const newMsg = document.getElementById('article-attachments-new-msg');
    const area   = document.getElementById('article-attachments-area');
    if (newMsg) newMsg.style.display = hasId ? 'none' : 'flex';
    if (area)   area.style.display   = hasId ? 'block' : 'none';
}

function renderAttachmentsInModal(attachments) {
    const list = document.getElementById('article-attachments-list');
    if (!list) return;

    if (!attachments || attachments.length === 0) {
        list.innerHTML = '<div style="font-size:12px;color:var(--muted);padding:4px 0">Nenhum anexo ainda.</div>';
        return;
    }

    list.innerHTML = attachments.map(a => {
        const icon = (a.mime_type || '').includes('pdf') ? 'picture_as_pdf' : 'insert_drive_file';
        const size = formatAttachmentSize(a.file_size || 0);
        return `
            <div class="kb-attachment-modal-item" data-attachment-id="${a.id}">
                <span class="material-icons">${icon}</span>
                <span class="kb-attachment-modal-item-name" title="${escapeHtml(a.original_name)}">${escapeHtml(a.original_name)}</span>
                <span class="kb-attachment-modal-item-size">${size}</span>
                <button type="button" class="kb-attachment-delete-btn" onclick="deleteAttachment(${a.id})" title="Remover anexo">
                    <span class="material-icons">delete</span>
                </button>
            </div>`;
    }).join('');
}

function formatAttachmentSize(bytes) {
    if (bytes >= 1024 * 1024) return (bytes / 1024 / 1024).toFixed(1) + ' MB';
    if (bytes >= 1024)        return (bytes / 1024).toFixed(0) + ' KB';
    return bytes + ' B';
}

async function deleteAttachment(attachmentId) {
    const confirmed = await confirmDialog({
        type: 'danger',
        title: 'Remover anexo?',
        message: 'O arquivo será excluído permanentemente.',
        confirmText: 'Remover',
        cancelText: 'Cancelar'
    });
    if (!confirmed) return;

    const formData = new FormData();
    formData.append('attachment_id', attachmentId);
    formData.append('csrf_token', window.CSRF_TOKEN || '');

    try {
        const resp = await fetch('includes/api/kb/deletar_anexo.php', {
            method: 'POST',
            body: formData
        });
        const data = await resp.json();
        if (data.success) {
            // Remover item da lista
            const item = document.querySelector(`[data-attachment-id="${attachmentId}"]`);
            if (item) item.remove();
            showToast('Anexo removido.', 'success');
        } else {
            showToast(data.message || 'Erro ao remover anexo.', 'error');
        }
    } catch (err) {
        showToast('Erro de comunicação ao remover anexo.', 'error');
    }
}

// Upload de arquivo
const attachmentFileInput = document.getElementById('article-attachment-file');
if (attachmentFileInput) {
    attachmentFileInput.addEventListener('change', async function() {
        const file = this.files[0];
        const articleId = document.getElementById('article-id').value;
        if (!file || !articleId) return;

        const progress = document.getElementById('article-upload-progress');
        const bar = progress?.querySelector('.kb-upload-progress-bar');
        if (progress) { progress.style.display = 'block'; }
        if (bar) bar.style.width = '30%';

        const formData = new FormData();
        formData.append('article_id', articleId);
        formData.append('file', file);
        formData.append('csrf_token', window.CSRF_TOKEN || '');

        try {
            if (bar) bar.style.width = '60%';
            const resp = await fetch('includes/api/kb/upload_anexo.php', {
                method: 'POST',
                body: formData
            });
            const data = await resp.json();
            if (bar) bar.style.width = '100%';

            setTimeout(() => { if (progress) progress.style.display = 'none'; if (bar) bar.style.width = '0'; }, 600);

            if (data.success) {
                showToast('Arquivo enviado com sucesso!', 'success');
                // Recarregar lista de anexos
                const artResp = await fetch(`includes/api/kb/visualizar_artigo.php?id=${articleId}&admin=1`);
                const artData = await artResp.json();
                if (artData.success) renderAttachmentsInModal(artData.data.attachments || []);
            } else {
                showToast(data.message || 'Erro no upload.', 'error');
            }
        } catch (err) {
            if (progress) progress.style.display = 'none';
            showToast('Erro de comunicação no upload.', 'error');
        }

        // Limpar input para permitir reenvio do mesmo arquivo
        this.value = '';
    });
}

document.getElementById('article-form').addEventListener('submit', function(e) {
    e.preventDefault();

    const categoryId = document.getElementById('article-category').value;
    const title = document.getElementById('article-title').value;

    if (!categoryId) {
        showToast('Selecione uma categoria', 'error');
        return;
    }

    if (!title || title.trim() === '') {
        showToast('Digite um título para o artigo', 'error');
        return;
    }

    const formData = new FormData();
    const id = document.getElementById('article-id').value;
    if (id) formData.append('id', id);

    formData.append('category_id', categoryId);
    formData.append('title', title);
    formData.append('summary', document.getElementById('article-summary').value);
    // Protege contra editor não inicializado (evita throw que silenciava o save)
    var _ed = (typeof tinymce !== 'undefined') ? tinymce.get('article-content') : null;
    var _content = _ed ? _ed.getContent() : (document.getElementById('article-content') ? document.getElementById('article-content').value : '');
    formData.append('content', _content);
    formData.append('status', document.getElementById('article-status').value);
    formData.append('visibility', document.getElementById('article-visibility').value);
    formData.append('featured', document.getElementById('article-featured').checked ? 1 : 0);

    const tags = document.getElementById('article-tags').value.split(',').map(t => t.trim()).filter(t => t);
    formData.append('tags', JSON.stringify(tags));

    fetch('includes/api/kb/salvar_artigo.php', {
        method: 'POST',
        body: appendCsrf(formData)
    })
    .then(res => res.json())
    .then(data => {
        if (!data.success) {
            showToast(data.message || 'Erro ao salvar artigo', 'error');
            return;
        }
        loadArticles();
        if (!id && data.article_id) {
            // Artigo NOVO: passa para modo edição e libera os anexos,
            // para o usuário anexar arquivos sem reabrir o modal.
            document.getElementById('article-id').value = data.article_id;
            const t = document.getElementById('article-modal-title');
            if (t) t.textContent = 'Editar Artigo';
            renderAttachmentsInModal([]);
            showAttachmentsArea(true);
            // Mensagem única, verde (sucesso) — premissa de cores do toast
            showToast('Artigo salvo! Agora você pode anexar arquivos.', 'success');
        } else {
            showToast(data.message || 'Artigo salvo!', 'success');
            closeArticleModal();
        }
    })
    .catch(err => {
        console.error('Erro ao salvar artigo:', err);
        showToast('Erro ao salvar artigo', 'error');
    });
});

document.getElementById('category-form').addEventListener('submit', function(e) {
    e.preventDefault();

    const formData = new FormData();
    formData.append('action', 'salvar');

    const id = document.getElementById('category-id').value;
    if (id) formData.append('id', id);

    formData.append('application_id', document.getElementById('category-application').value);
    formData.append('parent_id', document.getElementById('category-parent').value);
    formData.append('name', document.getElementById('category-name').value);
    formData.append('description', document.getElementById('category-description').value);
    formData.append('icon', document.getElementById('category-icon').value);
    formData.append('color', document.getElementById('category-color').value);
    formData.append('sort_order', document.getElementById('category-sort-order').value);

    fetch('includes/api/kb/gerenciar_categorias.php', {
        method: 'POST',
        body: appendCsrf(formData)
    })
    .then(res => res.json())
    .then(data => {
        showToast(data.message, data.success ? 'success' : 'error');
        if (data.success) {
            closeCategoryModal();
            loadCategories();
        }
    });
});

// Inicializar TinyMCE com tema sincronizado
var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
tinymce.init({
    selector: '#article-content',
    height: 400,
    menubar: false,
    branding: false,
    promotion: false,
    license_key: 'gpl',
    skin: isDark ? 'oxide-dark' : 'oxide',
    content_css: isDark ? 'dark' : 'default',
    plugins: 'lists link image table code autoresize',
    toolbar: 'undo redo | blocks | bold italic underline | bullist numlist | link table | code',
    content_style: isDark
        ? 'body { font-family: Arial, sans-serif; font-size: 14px; line-height: 1.6; background:#101827; color:#e8eef7; }'
        : 'body { font-family: Arial, sans-serif; font-size: 14px; line-height: 1.6; }'
});

loadArticles();
loadCategories();
loadApplications();

// ===== APLICAÇÕES =====
function loadApplications() {
    fetch('includes/api/kb/gerenciar_aplicacoes.php?action=listar')
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                applications = data.data;
                renderApplicationsTable();
            } else {
                console.error('Erro ao carregar aplicações:', data.message);
                showToast('Erro ao carregar aplicações: ' + data.message, 'error');
            }
        })
        .catch(err => {
            console.error('Erro na requisição de aplicações:', err);
            showToast('Erro na requisição de aplicações', 'error');
        });
}

function renderApplicationsTable() {
    const tbody = document.getElementById('applications-tbody');
    console.log('Renderizando aplicações:', applications);

    if (!tbody) {
        console.error('Elemento applications-tbody não encontrado!');
        return;
    }

    if (!applications || applications.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="7" class="empty-state">
                    <div class="material-icons">apps</div>
                    <h3>Nenhuma aplicação encontrada</h3>
                    <p>Clique em "Nova Aplicação" para começar</p>
                </td>
            </tr>
        `;
        return;
    }

    tbody.innerHTML = applications.map(app => `
        <tr>
            <td>
                <span class="material-icons" style="font-size: 24px; color: ${escapeHtml(app.color || '#2f86d3')}">${escapeHtml(app.icon || 'apps')}</span>
            </td>
            <td><strong>${escapeHtml(app.name)}</strong></td>
            <td style="max-width: 300px;">${escapeHtml(app.description || '-')}</td>
            <td>
                <div style="width: 40px; height: 40px; background: ${escapeHtml(app.color || '#2f86d3')}; border-radius: 8px; border: 2px solid var(--line);"></div>
            </td>
            <td><span class="badge badge-secondary">${app.sort_order}</span></td>
            <td><span class="badge ${app.is_active == 1 ? 'badge-success' : 'badge-secondary'}"><span class="material-icons">${app.is_active == 1 ? 'check_circle' : 'block'}</span>${app.is_active == 1 ? 'Ativo' : 'Inativo'}</span></td>
            <td>
                <button class="action-btn" onclick="editApplication(${app.id})" title="Editar">
                    <span class="material-icons">edit</span>
                </button>
                <button class="action-btn" onclick="deleteApplication(${app.id})" title="Deletar">
                    <span class="material-icons">delete</span>
                </button>
            </td>
        </tr>
    `).join('');

    updateStats();
}

function openApplicationModal(appId = null) {
    if (appId) {
        const app = applications.find(a => a.id == appId);
        if (app) {
            document.getElementById('application-modal-title').textContent = 'Editar Aplicação';
            document.getElementById('application-id').value = app.id;
            document.getElementById('application-name').value = app.name;
            document.getElementById('application-description').value = app.description || '';
            document.getElementById('application-icon').value = app.icon;
            document.getElementById('application-color').value = app.color;
            document.getElementById('application-sort-order').value = app.sort_order;
            document.getElementById('application-active').checked = app.is_active == 1;
        }
    } else {
        document.getElementById('application-modal-title').textContent = 'Nova Aplicação';
        document.getElementById('application-form').reset();
        document.getElementById('application-id').value = '';
        document.getElementById('application-active').checked = true;
    }

    document.getElementById('application-modal').classList.add('active');

    // Reinicializar color picker
    setTimeout(() => {
        if (typeof initColorPicker === 'function') {
            const colorInput = document.getElementById('application-color');
            const existingPicker = colorInput.previousElementSibling;
            if (existingPicker && existingPicker.classList.contains('color-picker-wrapper')) {
                existingPicker.remove();
            }
            const defaultColor = appId ? (applications.find(a => a.id == appId)?.color || '#2f86d3') : '#2f86d3';
            initColorPicker('application-color', defaultColor);
        }
    }, 100);
}

function closeApplicationModal() {
    document.getElementById('application-modal').classList.remove('active');
}

function editApplication(id) {
    openApplicationModal(id);
}

function deleteApplication(id) {
    const app = applications.find(a => a.id == id);
    const appName = app ? app.name : 'esta aplicação';

    confirmDialog({
        type: 'danger',
        title: 'Excluir aplicação',
        message: `Deseja realmente excluir a aplicação "${appName}"?`,
        details: 'Esta ação não poderá ser desfeita. Certifique-se de que não há categorias ou artigos vinculados.',
        confirmText: 'Sim, excluir',
        cancelText: 'Cancelar'
    }).then(confirmed => {
        if (!confirmed) return;

        const formData = new FormData();
        formData.append('action', 'deletar');
        formData.append('id', id);

        fetch('includes/api/kb/gerenciar_aplicacoes.php', {
            method: 'POST',
            body: appendCsrf(formData)
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                showToast(data.message, 'success');
                loadApplications();
            } else {
                showToast(data.message, 'error');
            }
        })
        .catch(err => {
            console.error('Erro ao deletar aplicação:', err);
            showToast('Erro ao processar a requisição', 'error');
        });
    });
}

document.getElementById('application-form').addEventListener('submit', function(e) {
    e.preventDefault();

    const formData = new FormData();
    formData.append('action', 'salvar');

    const id = document.getElementById('application-id').value;
    if (id) formData.append('id', id);

    formData.append('name', document.getElementById('application-name').value);
    formData.append('description', document.getElementById('application-description').value);
    formData.append('icon', document.getElementById('application-icon').value);
    formData.append('color', document.getElementById('application-color').value);
    formData.append('sort_order', document.getElementById('application-sort-order').value);
    if (document.getElementById('application-active').checked) {
        formData.append('is_active', '1');
    }

    fetch('includes/api/kb/gerenciar_aplicacoes.php', {
        method: 'POST',
        body: appendCsrf(formData)
    })
    .then(res => res.json())
    .then(data => {
        showToast(data.message, data.success ? 'success' : 'error');
        if (data.success) {
            closeApplicationModal();
            loadApplications();
        }
    });
});

// Função para atualizar estatísticas
function updateStats() {
    const statArticles = document.getElementById('stat-articles');
    const statCategories = document.getElementById('stat-categories');
    const statApplications = document.getElementById('stat-applications');

    if (statArticles) {
        statArticles.textContent = articles.length;
    }

    if (statCategories) {
        statCategories.textContent = categories.length;
    }

    if (statApplications) {
        statApplications.textContent = applications.length;
    }
}
