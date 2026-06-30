// Gestão do Conhecimento - Modo Usuário
let currentApp = null;
let currentCategory = null;
let currentArticle = null;
let allApplications = [];
let initialAppHandled = false;

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function safeColor(value) {
    const color = String(value ?? '').trim();
    return /^#[0-9a-fA-F]{3,8}$/.test(color) ? color : '#2f86d3';
}

function safeIcon(value) {
    const icon = String(value ?? '').trim();
    return /^[a-z0-9_]+$/i.test(icon) ? icon : 'folder';
}

function getInitialAppId() {
    const params = new URLSearchParams(window.location.search);
    const appId = Number(params.get('app') || 0);
    return Number.isInteger(appId) && appId > 0 ? appId : null;
}

function loadApplications() {
    fetch('includes/api/kb/listar_aplicacoes.php')
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                allApplications = Array.isArray(data.data) ? data.data : [];
                const initialAppId = initialAppHandled ? null : getInitialAppId();
                const initialApp = initialAppId
                    ? allApplications.find(app => Number(app.id) === initialAppId)
                    : null;

                if (initialApp) {
                    initialAppHandled = true;
                    loadCategories(initialApp.id, initialApp.name);
                } else {
                    renderApplications(allApplications);
                }
            }
        });
}

function renderApplications(apps) {
    updateBreadcrumb([]);
    const html = `
        <div class="kb-apps-grid">
            ${apps.map(app => `
                <div class="kb-app-card" data-app-id="${Number(app.id)}" style="border-left: 4px solid ${safeColor(app.color)}">
                    <div class="kb-app-icon material-icons" style="color: ${safeColor(app.color)}">${safeIcon(app.icon)}</div>
                    <div class="kb-app-name">${escapeHtml(app.name)}</div>
                    <div class="kb-app-desc">${escapeHtml(app.description || '')}</div>
                </div>
            `).join('')}
        </div>
    `;
    document.getElementById('kb-content').innerHTML = html;
    document.querySelectorAll('.kb-app-card[data-app-id]').forEach(card => {
        card.addEventListener('click', () => {
            const appId = Number(card.dataset.appId);
            const app = allApplications.find(item => Number(item.id) === appId);
            if (app) {
                loadCategories(app.id, app.name);
            }
        });
    });
    currentApp = null;
    currentCategory = null;
}

function loadCategories(appId, appName, parentId = null, allowFlatFallback = true) {
    currentApp = { id: appId, name: appName };

    const url = `includes/api/kb/listar_categorias.php?application_id=${appId}${parentId ? '&parent_id=' + parentId : '&parent_id='}`;

    fetch(url)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (!parentId && allowFlatFallback && Array.isArray(data.data) && data.data.length === 0) {
                    loadFlatCategories(appId, appName);
                    return;
                }
                renderCategories(data.data, appName, parentId);
            }
        });
}

function loadFlatCategories(appId, appName) {
    fetch(`includes/api/kb/listar_categorias.php?application_id=${appId}&flat=1`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                renderCategories(Array.isArray(data.data) ? data.data : [], appName, null);
            }
        });
}

function renderCategories(categories, appName, parentId) {
    const breadcrumb = [{ name: appName, action: () => loadCategories(currentApp.id, currentApp.name) }];
    updateBreadcrumb(breadcrumb);

    if (categories.length === 0) {
        document.getElementById('kb-content').innerHTML = `
            <a href="#" class="btn btn-secondary" onclick="loadApplications(); return false;" style="display: inline-flex; align-items: center; gap: 8px; text-decoration: none; margin-bottom: 20px;">
                <span class="material-icons">arrow_back</span>
                Voltar
            </a>
            <div class="kb-empty">
                <div class="material-icons">folder_open</div>
                <p>Nenhuma categoria encontrada</p>
            </div>
        `;
        return;
    }

    const html = `
        <a href="#" class="btn btn-secondary" onclick="loadApplications(); return false;" style="display: inline-flex; align-items: center; gap: 8px; text-decoration: none; margin-bottom: 20px;">
            <span class="material-icons">arrow_back</span>
            Voltar
        </a>
        <div class="kb-categories-list">
            ${categories.map(cat => `
                <div class="kb-category-item" data-category-id="${Number(cat.id)}">
                    <span class="kb-category-icon material-icons" style="color: ${safeColor(cat.color)}">${safeIcon(cat.icon)}</span>
                    <div>
                        <div style="font-weight: 600; font-size: 15px;">${escapeHtml(cat.name)}</div>
                        ${cat.description ? `<div style="font-size: 13px; color: #999;">${escapeHtml(cat.description)}</div>` : ''}
                    </div>
                </div>
            `).join('')}
        </div>
    `;
    document.getElementById('kb-content').innerHTML = html;
    document.querySelectorAll('.kb-category-item[data-category-id]').forEach(item => {
        item.addEventListener('click', () => {
            const categoryId = Number(item.dataset.categoryId);
            const category = categories.find(cat => Number(cat.id) === categoryId);
            if (category) {
                loadArticles(category.id, category.name);
            }
        });
    });
}

function loadArticles(categoryId, categoryName) {
    currentCategory = { id: categoryId, name: categoryName };

    fetch(`includes/api/kb/buscar_artigos.php?category_id=${categoryId}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                renderArticles(data.data, categoryName);
            }
        });
}

function renderArticles(articles, categoryName) {
    const breadcrumb = [
        { name: currentApp.name, action: () => loadCategories(currentApp.id, currentApp.name) },
        { name: categoryName }
    ];
    updateBreadcrumb(breadcrumb);

    if (articles.length === 0) {
        document.getElementById('kb-content').innerHTML = `
            <a href="#" class="btn btn-secondary" onclick="loadCategories(${currentApp.id}, '${currentApp.name}'); return false;" style="display: inline-flex; align-items: center; gap: 8px; text-decoration: none; margin-bottom: 20px;">
                <span class="material-icons">arrow_back</span>
                Voltar
            </a>
            <div class="kb-empty">
                <div class="material-icons">description</div>
                <p>Nenhum artigo encontrado</p>
            </div>
        `;
        return;
    }

    const html = `
        <a href="#" class="btn btn-secondary" onclick="loadCategories(${currentApp.id}, '${currentApp.name}'); return false;" style="display: inline-flex; align-items: center; gap: 8px; text-decoration: none; margin-bottom: 20px;">
            <span class="material-icons">arrow_back</span>
            Voltar
        </a>
        <div class="kb-articles-list">
            ${articles.map(art => `
                <div class="kb-article-card" data-article-id="${Number(art.id)}">
                    <div class="kb-article-title">
                        ${art.featured ? '<span class="kb-article-badge kb-article-featured"><span class="material-icons" style="font-size: 14px;">star</span>Destaque</span> ' : ''}
                        ${escapeHtml(art.title)}
                    </div>
                    ${art.summary ? `<div class="kb-article-summary">${escapeHtml(art.summary)}</div>` : ''}
                    <div class="kb-article-meta">
                        <span><span class="material-icons" style="font-size: 14px; vertical-align: middle;">visibility</span> ${Number(art.views || 0)} visualizações</span>
                        <span><span class="material-icons" style="font-size: 14px; vertical-align: middle;">person</span> ${escapeHtml(art.author_name || 'Sistema')}</span>
                    </div>
                </div>
            `).join('')}
        </div>
    `;
    document.getElementById('kb-content').innerHTML = html;
    document.querySelectorAll('.kb-article-card[data-article-id]').forEach(card => {
        card.addEventListener('click', () => viewArticle(Number(card.dataset.articleId)));
    });
}

function viewArticle(articleId) {
    fetch(`includes/api/kb/visualizar_artigo.php?id=${articleId}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                renderArticle(data.data);
            }
        });
}

function renderArticle(article) {
    currentArticle = article;
    if (!currentApp && article.application_id) {
        currentApp = {
            id: article.application_id,
            name: article.application_name || 'Aplicação'
        };
    }

    const breadcrumb = [
        { name: article.application_name, action: () => loadCategories(article.application_id || currentApp.id, article.application_name || currentApp.name) },
        { name: article.category_name, action: () => loadArticles(article.category_id, article.category_name) },
        { name: article.title }
    ];
    updateBreadcrumb(breadcrumb);

    const html = `
        <a href="#" class="kb-back-btn" onclick="loadArticles(${article.category_id}, '${article.category_name}'); return false;">
            <span class="material-icons">arrow_back</span> Voltar
        </a>
        <div class="kb-article-content">
            <h1>${escapeHtml(article.title)}</h1>
            <div class="kb-article-meta" style="margin-bottom: 20px;">
                <span><span class="material-icons" style="font-size: 14px; vertical-align: middle;">person</span> ${escapeHtml(article.author_name || 'Sistema')}</span>
                <span><span class="material-icons" style="font-size: 14px; vertical-align: middle;">visibility</span> ${Number(article.views || 0)} visualizações</span>
                <span><span class="material-icons" style="font-size: 14px; vertical-align: middle;">calendar_today</span> ${new Date(article.created_at).toLocaleDateString('pt-BR')}</span>
            </div>
            ${Array.isArray(article.tags) && article.tags.length > 0 ? `
                <div class="kb-tags">
                    ${article.tags.map(tag => `<span class="kb-tag">${escapeHtml(tag.name)}</span>`).join('')}
                </div>
            ` : ''}
            <div style="margin-top: 30px;">
                ${article.content || '<p>Conteúdo não disponível</p>'}
            </div>
            <div class="kb-feedback">
                <div class="kb-feedback-question">Este artigo foi útil?</div>
                <div class="kb-feedback-buttons">
                    <button class="kb-feedback-btn" onclick="voteFeedback(${article.id}, 'yes', this)">
                        <span class="material-icons">thumb_up</span>
                        Sim (${article.helpful_yes})
                    </button>
                    <button class="kb-feedback-btn" onclick="voteFeedback(${article.id}, 'no', this)">
                        <span class="material-icons">thumb_down</span>
                        Não (${article.helpful_no})
                    </button>
                </div>
            </div>
        </div>
    `;
    document.getElementById('kb-content').innerHTML = html;
}

function voteFeedback(articleId, vote, btn) {
    const formData = new FormData();
    formData.append('article_id', articleId);
    formData.append('vote', vote);
    if (window.CSRF_TOKEN) {
        formData.append('csrf_token', window.CSRF_TOKEN);
    }

    fetch('includes/api/kb/votar_feedback.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            btn.classList.add('voted');
            if (window.showToast) window.showToast('Obrigado pelo seu feedback!', 'success');
            viewArticle(articleId);
        } else {
            if (window.showToast) window.showToast(data.message || 'Não foi possível registrar o voto.', 'error');
        }
    });
}

function updateBreadcrumb(items) {
    if (items.length === 0) {
        document.getElementById('kb-breadcrumb').innerHTML = '';
        return;
    }

    const html = items.map((item, idx) => {
        if (idx === items.length - 1) {
            return escapeHtml(item.name);
        } else {
            return `<a href="#" data-breadcrumb-index="${idx}">${escapeHtml(item.name)}</a>`;
        }
    }).join(' <span class="material-icons" style="font-size: 14px;">chevron_right</span> ');

    document.getElementById('kb-breadcrumb').innerHTML = html;
    document.querySelectorAll('#kb-breadcrumb [data-breadcrumb-index]').forEach(link => {
        link.addEventListener('click', event => {
            event.preventDefault();
            const index = Number(link.dataset.breadcrumbIndex);
            if (items[index] && typeof items[index].action === 'function') {
                items[index].action();
            }
        });
    });
}

document.getElementById('kb-search-input').addEventListener('keyup', function(e) {
    if (e.key === 'Enter') {
        const term = this.value.trim();
        if (term.length >= 3) {
            searchArticles(term);
        }
    }
});

function searchArticles(term) {
    fetch(`includes/api/kb/buscar_artigos.php?search=${encodeURIComponent(term)}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                renderSearchResults(data.data, term);
            }
        });
}

function renderSearchResults(articles, term) {
    updateBreadcrumb([{ name: `Resultados para "${term}"` }]);

    if (articles.length === 0) {
        document.getElementById('kb-content').innerHTML = `
            <a href="#" class="kb-back-btn" onclick="loadApplications(); return false;">
                <span class="material-icons">arrow_back</span> Voltar
            </a>
            <div class="kb-empty">
                <div class="material-icons">search_off</div>
                <p>Nenhum resultado encontrado para "${escapeHtml(term)}"</p>
            </div>
        `;
        return;
    }

    const html = `
        <a href="#" class="btn btn-secondary" onclick="loadApplications(); return false;" style="display: inline-flex; align-items: center; gap: 8px; text-decoration: none; margin-bottom: 20px;">
            <span class="material-icons">arrow_back</span>
            Voltar
        </a>
        <div class="kb-articles-list">
            ${articles.map(art => `
                <div class="kb-article-card" data-article-id="${Number(art.id)}">
                    <div class="kb-article-title">${escapeHtml(art.title)}</div>
                    ${art.summary ? `<div class="kb-article-summary">${escapeHtml(art.summary)}</div>` : ''}
                    <div class="kb-article-meta">
                        <span><span class="material-icons" style="font-size: 14px; vertical-align: middle;">folder</span> ${escapeHtml(art.category_name)}</span>
                        <span><span class="material-icons" style="font-size: 14px; vertical-align: middle;">visibility</span> ${Number(art.views || 0)}</span>
                    </div>
                </div>
            `).join('')}
        </div>
    `;
    document.getElementById('kb-content').innerHTML = html;
    document.querySelectorAll('.kb-article-card[data-article-id]').forEach(card => {
        card.addEventListener('click', () => viewArticle(Number(card.dataset.articleId)));
    });
}

loadApplications();
