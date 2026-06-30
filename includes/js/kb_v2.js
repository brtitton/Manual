document.addEventListener("DOMContentLoaded", function() {
        // Sidebar toggle
        document.querySelectorAll('.submenu-toggle').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                let item = btn.parentElement;
                item.classList.toggle('open');
            });
        });

        const btn = document.getElementById('sidebar-toggle');
        const icon = document.getElementById('sidebar-toggle-icon');
        const sidebar = document.querySelector('.sidebar');

        function updateBtnPosition() {
            if (sidebar && (sidebar.classList.contains('fixa') || sidebar.matches(':hover'))) {
                btn.classList.add('expanded');
            } else {
                btn.classList.remove('expanded');
            }
        }

        if (btn && sidebar && icon) {
            btn.addEventListener('click', function() {
                sidebar.classList.toggle('fixa');
                icon.textContent = sidebar.classList.contains('fixa') ? "close" : "chevron_right";
                updateBtnPosition();
            });

            sidebar.addEventListener('mouseenter', updateBtnPosition);
            sidebar.addEventListener('mouseleave', updateBtnPosition);
        }

        // KB Logic
        let allArticles = [];
        let allApps = [];
        let allCategories = [];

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

        function escapeRegExp(value) {
            return String(value ?? '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        }

        function safeColor(value, fallback = '#2f86d3') {
            const color = String(value ?? '').trim();
            return /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(color) ? color : fallback;
        }

        function safeIcon(value) {
            const icon = String(value ?? 'apps').trim();
            return /^[a-z0-9_]+$/i.test(icon) ? icon : 'apps';
        }

        // Carregar dados
        async function loadData() {
            try {
                const [appsRes, articlesRes, categoriesRes] = await Promise.all([
                    fetch('includes/api/kb/listar_aplicacoes.php'),
                    fetch('includes/api/kb/buscar_artigos.php?limit=1000'),
                    fetch('includes/api/kb/listar_categorias.php?flat=1')
                ]);

                const appsData = await appsRes.json();
                const articlesData = await articlesRes.json();
                const categoriesData = await categoriesRes.json();

                if (appsData.success) {
                    allApps = appsData.data;
                }

                if (articlesData.success) {
                    allArticles = articlesData.data;
                }

                if (categoriesData.success) {
                    allCategories = categoriesData.data;
                }

                renderApps(allApps);
                updateStats();

                const urlParams = new URLSearchParams(window.location.search);
                const initialAppId = Number(urlParams.get('app') || 0);
                if (initialAppId > 0 && allApps.some(app => Number(app.id) === initialAppId)) {
                    viewApp(initialAppId);
                }

                // Pré-busca via ?q= (ex.: vindo do botão "Base de Conhecimento" do openticket)
                const initialQuery = (urlParams.get('q') || '').trim();
                if (initialQuery.length >= 2) {
                    const gs = document.getElementById('globalSearch');
                    if (gs) {
                        gs.value = initialQuery;
                        if (typeof performSearch === 'function') performSearch(initialQuery);
                    }
                }
            } catch (error) {
                console.error('Erro ao carregar dados:', error);
                showToast('Erro ao carregar dados da base de conhecimento', 'error');
            }
        }

        function updateStats() {
            document.getElementById('stat-total-articles').textContent = allArticles.length;
            document.getElementById('stat-total-apps').textContent = allApps.length;
            document.getElementById('stat-total-categories').textContent = allCategories.length;
            const featuredEl = document.getElementById('stat-total-featured');
            if (featuredEl) {
                featuredEl.textContent = allArticles.filter(article => Number(article.featured || 0) === 1).length;
            }
        }

        let currentView = localStorage.getItem('kb-view-mode') || 'grid';

        function renderApps(apps) {
            const grid = document.getElementById('appsGrid');
            const container = document.getElementById('appsContainer');

            if (!apps || apps.length === 0) {
                grid.innerHTML = '<p style="text-align:center;color:var(--muted);padding:40px;">Nenhuma aplicação disponível</p>';
                return;
            }

            // Aplicar classe de visualização
            container.className = `kb-apps-container view-${currentView}`;

            if (currentView === 'grid') {
                grid.innerHTML = apps.map(app => {
                    const appId = Number(app.id || 0);
                    const appColor = safeColor(app.color);
                    const appArticles = allArticles.filter(art => art.application_id == appId);
                    const appCategories = allCategories.filter(cat => cat.application_id == appId);
                    const appName = escapeHtml(app.name);
                    const appDescription = escapeHtml(app.description || 'Navegue pelos artigos e recursos desta aplicação');
                    const appIcon = escapeHtml(safeIcon(app.icon));

                    return `
                        <div class="kb-app-card" onclick="viewApp(${appId})">
                            <div class="kb-app-header">
                                <span class="material-icons kb-app-icon" style="color: ${appColor}">${appIcon}</span>
                                <div class="kb-app-title">${appName}</div>
                            </div>
                            <div class="kb-app-description">${appDescription}</div>
                            <div class="kb-app-footer">
                                <div class="kb-app-footer-item">
                                    <span class="material-icons">article</span>
                                    ${appArticles.length} artigos
                                </div>
                                <div class="kb-app-footer-item">
                                    <span class="material-icons">category</span>
                                    ${appCategories.length} categorias
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            } else {
                // LIST VIEW
                grid.innerHTML = apps.map(app => {
                    const appId = Number(app.id || 0);
                    const appColor = safeColor(app.color);
                    const appArticles = allArticles.filter(art => art.application_id == appId);
                    const appCategories = allCategories.filter(cat => cat.application_id == appId);
                    const appName = escapeHtml(app.name);
                    const appDescription = escapeHtml(app.description || 'Navegue pelos artigos e recursos desta aplicação');
                    const appIcon = escapeHtml(safeIcon(app.icon));

                    return `
                        <div class="kb-app-card" onclick="viewApp(${appId})">
                            <span class="material-icons kb-app-icon" style="color: ${appColor}">${appIcon}</span>
                            <div class="kb-app-info">
                                <div class="kb-app-title">${appName}</div>
                                <div class="kb-app-description">${appDescription}</div>
                            </div>
                            <div class="kb-app-stats">
                                <div class="kb-app-stat">
                                    <span class="material-icons">article</span>
                                    <span>${appArticles.length}</span>
                                </div>
                                <div class="kb-app-stat">
                                    <span class="material-icons">category</span>
                                    <span>${appCategories.length}</span>
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            }
        }

        // VIEW TOGGLE
        const viewBtns = document.querySelectorAll('.kb-view-btn');
        viewBtns.forEach(btn => {
            // Set initial state
            btn.classList.toggle('active', btn.dataset.view === currentView);

            btn.addEventListener('click', function() {
                currentView = this.dataset.view;
                localStorage.setItem('kb-view-mode', currentView);

                viewBtns.forEach(b => b.classList.remove('active'));
                this.classList.add('active');

                renderApps(allApps);
            });
        });

        /**
         * Visualizar aplicação específica com categorias e artigos
         * @param {number} appId - ID da aplicação
         */
        window.viewApp = function(appId) {
            const app = allApps.find(a => Number(a.id) === Number(appId));

            if (!app) {
                showToast('Aplicação não encontrada', 'error');
                return;
            }

            // Ocultar toolbar e grid de aplicações
            const toolbar = document.querySelector('.kb-toolbar');
            const appsContainer = document.getElementById('appsContainer');

            if (toolbar) toolbar.style.display = 'none';
            if (appsContainer) appsContainer.style.display = 'none';

            // Mostrar visualização da aplicação
            const applicationView = document.getElementById('applicationView');
            if (applicationView) {
                applicationView.style.display = 'block';
                renderApplicationView(appId, app);
            }

            // Scroll suave para o topo
            window.scrollTo({ top: 0, behavior: 'smooth' });
        };

        /**
         * Voltar para grid de aplicações
         */
        window.backToApps = function() {
            // Mostrar toolbar e grid de aplicações
            const toolbar = document.querySelector('.kb-toolbar');
            const appsContainer = document.getElementById('appsContainer');

            if (toolbar) toolbar.style.display = 'flex';
            if (appsContainer) appsContainer.style.display = 'block';

            // Ocultar visualização da aplicação
            const applicationView = document.getElementById('applicationView');
            if (applicationView) {
                applicationView.style.display = 'none';
            }

            // Scroll suave para o topo
            window.scrollTo({ top: 0, behavior: 'smooth' });
        };

        /**
         * Renderizar visualização completa da aplicação
         * @param {number} appId - ID da aplicação
         * @param {object} app - Objeto da aplicação
         */
        function renderApplicationView(appId, app) {
            const appArticles = allArticles.filter(art => Number(art.application_id) === Number(appId));
            const appCategories = allCategories.filter(cat => Number(cat.application_id) === Number(appId));

            const appColor = safeColor(app.color);
            const appIcon = safeIcon(app.icon);
            const appName = escapeHtml(app.name);
            const appDescription = escapeHtml(app.description || 'Navegue pelos artigos desta aplicação');

            // Renderizar header da aplicação
            const header = document.getElementById('appViewHeader');
            if (header) {
                header.innerHTML = `
                    <div class="kb-app-view-icon" style="background: ${appColor}20;">
                        <span class="material-icons" style="color: ${appColor};">${appIcon}</span>
                    </div>
                    <div class="kb-app-view-info">
                        <h2 class="kb-app-view-title">${appName}</h2>
                        <p class="kb-app-view-description">${appDescription}</p>
                    </div>
                    <div class="kb-app-view-stats">
                        <span class="kb-app-view-stat">
                            <span class="material-icons">article</span>
                            ${appArticles.length} ${appArticles.length === 1 ? 'artigo' : 'artigos'}
                        </span>
                        <span class="kb-app-view-stat">
                            <span class="material-icons">category</span>
                            ${appCategories.length} ${appCategories.length === 1 ? 'categoria' : 'categorias'}
                        </span>
                    </div>
                `;
            }

            // Renderizar categorias com artigos. Artigos sem categoria válida ficam em bloco próprio,
            // evitando a tela vazia quando há dados vinculados de forma incompleta.
            const content = document.getElementById('appViewContent');
            const empty = document.getElementById('appViewEmpty');
            const related = document.getElementById('appViewRelated');

            if (appArticles.length === 0) {
                if (content) content.style.display = 'none';
                if (empty) empty.style.display = 'flex';
                if (related) related.innerHTML = '';
                return;
            }

            if (empty) empty.style.display = 'none';
            if (content) {
                content.style.display = 'block';
                const usedArticleIds = new Set();
                const categorySections = appCategories.map(category => {
                    const categoryArticles = appArticles.filter(art => Number(art.category_id) === Number(category.id));

                    if (categoryArticles.length === 0) return '';
                    categoryArticles.forEach(article => usedArticleIds.add(Number(article.id)));

                    const categoryName = escapeHtml(category.name);

                    return `
                        <div class="kb-category-section" data-category-id="${category.id}">
                            <div class="kb-category-header" onclick="toggleCategory(${category.id})">
                                <div class="kb-category-title">
                                    <span class="material-icons">folder</span>
                                    <h3>${categoryName}</h3>
                                </div>
                                <div class="kb-category-right">
                                    <span class="kb-category-count">${categoryArticles.length} ${categoryArticles.length === 1 ? 'artigo' : 'artigos'}</span>
                                    <div class="kb-category-toggle">
                                        <span class="material-icons">expand_more</span>
                                    </div>
                                </div>
                            </div>
                            <div class="kb-category-body">
                                <div class="kb-articles-list">
                                    ${categoryArticles.map(article => {
                                        const articleId = Number(article.id || 0);
                                        const articleTitle = escapeHtml(article.title);
                                        const articleSummary = escapeHtml(article.summary || '');
                                        const articleViews = Number(article.views || 0);
                                        const createdAt = article.created_at ? new Date(article.created_at).toLocaleDateString('pt-BR') : '';

                                        return `
                                            <div class="kb-article-item" onclick="viewArticle(${articleId})" role="button" tabindex="0">
                                                <div class="kb-article-header">
                                                    <div class="kb-article-icon">
                                                        <span class="material-icons">article</span>
                                                    </div>
                                                    <div class="kb-article-info">
                                                        <h4 class="kb-article-title">${articleTitle}</h4>
                                                    </div>
                                                </div>
                                                ${articleSummary ? `<p class="kb-article-summary">${articleSummary}</p>` : ''}
                                                <div class="kb-article-meta">
                                                    ${articleViews > 0 ? `
                                                        <span class="kb-article-meta-item" title="Visualizações">
                                                            <span class="material-icons">visibility</span>
                                                            ${articleViews}
                                                        </span>
                                                    ` : ''}
                                                    ${createdAt ? `
                                                        <span class="kb-article-meta-item" title="Criado em">
                                                            <span class="material-icons">schedule</span>
                                                            ${createdAt}
                                                        </span>
                                                    ` : ''}
                                                </div>
                                            </div>
                                        `;
                                    }).join('')}
                                </div>
                            </div>
                        </div>
                    `;
                }).filter(html => html !== '');

                const uncategorizedArticles = appArticles.filter(article => !usedArticleIds.has(Number(article.id)));
                if (uncategorizedArticles.length > 0) {
                    categorySections.push(`
                        <div class="kb-category-section" data-category-id="uncategorized">
                            <div class="kb-category-header" onclick="toggleCategory('uncategorized')">
                                <div class="kb-category-title">
                                    <span class="material-icons">inventory_2</span>
                                    <h3>Artigos da aplicação</h3>
                                </div>
                                <div class="kb-category-right">
                                    <span class="kb-category-count">${uncategorizedArticles.length} ${uncategorizedArticles.length === 1 ? 'artigo' : 'artigos'}</span>
                                    <div class="kb-category-toggle">
                                        <span class="material-icons">expand_more</span>
                                    </div>
                                </div>
                            </div>
                            <div class="kb-category-body">
                                <div class="kb-articles-list">
                                    ${uncategorizedArticles.map(article => {
                                        const articleId = Number(article.id || 0);
                                        const articleTitle = escapeHtml(article.title);
                                        const articleSummary = escapeHtml(article.summary || '');
                                        const articleViews = Number(article.views || 0);
                                        const createdAt = article.created_at ? new Date(article.created_at).toLocaleDateString('pt-BR') : '';

                                        return `
                                            <div class="kb-article-item" onclick="viewArticle(${articleId})" role="button" tabindex="0">
                                                <div class="kb-article-header">
                                                    <div class="kb-article-icon">
                                                        <span class="material-icons">article</span>
                                                    </div>
                                                    <div class="kb-article-info">
                                                        <h4 class="kb-article-title">${articleTitle}</h4>
                                                    </div>
                                                </div>
                                                ${articleSummary ? `<p class="kb-article-summary">${articleSummary}</p>` : ''}
                                                <div class="kb-article-meta">
                                                    ${articleViews > 0 ? `
                                                        <span class="kb-article-meta-item" title="Visualizações">
                                                            <span class="material-icons">visibility</span>
                                                            ${articleViews}
                                                        </span>
                                                    ` : ''}
                                                    ${createdAt ? `
                                                        <span class="kb-article-meta-item" title="Criado em">
                                                            <span class="material-icons">schedule</span>
                                                            ${createdAt}
                                                        </span>
                                                    ` : ''}
                                                </div>
                                            </div>
                                        `;
                                    }).join('')}
                                </div>
                            </div>
                        </div>
                    `);
                }

                content.innerHTML = categorySections.join('');
            }

            if (related) related.innerHTML = '';
        }

        /**
         * Toggle accordion de categoria
         * @param {number} categoryId - ID da categoria
         */
        window.toggleCategory = function(categoryId) {
            const section = document.querySelector(`.kb-category-section[data-category-id="${categoryId}"]`);
            if (section) {
                section.classList.toggle('collapsed');
            }
        };

        // BUSCA GLOBAL
        const searchInput = document.getElementById('globalSearch');
        const searchResults = document.getElementById('searchResults');
        let searchTimeout;

        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            const query = this.value.trim();

            if (query.length < 2) {
                searchResults.classList.remove('active');
                return;
            }

            searchTimeout = setTimeout(() => performSearch(query), 300);
        });

        searchInput.addEventListener('focus', function() {
            if (this.value.trim().length >= 2) {
                searchResults.classList.add('active');
            }
        });

        // Fechar ao clicar fora
        document.addEventListener('click', function(e) {
            if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
                searchResults.classList.remove('active');
            }
        });

        function performSearch(query) {
            const lowerQuery = query.toLowerCase();

            const results = allArticles.filter(article => {
                const titleMatch = article.title.toLowerCase().includes(lowerQuery);
                const summaryMatch = (article.summary || '').toLowerCase().includes(lowerQuery);
                const contentMatch = (article.content || '').toLowerCase().includes(lowerQuery);

                return titleMatch || summaryMatch || contentMatch;
            }).slice(0, 10); // Limitar a 10 resultados

            renderSearchResults(results, query);
        }

        function renderSearchResults(results, query) {
            if (results.length === 0) {
                searchResults.innerHTML = `
                    <div class="search-result-empty">
                        <div class="material-icons">search_off</div>
                        <p>Nenhum resultado encontrado para "${escapeHtml(query)}"</p>
                    </div>
                `;
            } else {
                searchResults.innerHTML = results.map(article => {
                    const app = allApps.find(a => a.id == article.application_id);
                    const appName = escapeHtml(app ? app.name : 'Geral');
                    const appColor = safeColor(app ? app.color : '#2f86d3');
                    const articleId = Number(article.id || 0);
                    const views = Number(article.views || 0);
                    const categoryName = escapeHtml(article.category_name || 'Sem categoria');

                    // Destacar termo buscado
                    const highlightedTitle = highlightText(article.title, query);
                    const highlightedSummary = highlightText(article.summary || '', query);

                    return `
                        <div class="search-result-item" onclick="viewArticle(${articleId})">
                            <div class="search-result-header">
                                <span class="search-result-app" style="background: ${appColor}20; color: ${appColor};">${appName}</span>
                            </div>
                            <div class="search-result-title">${highlightedTitle}</div>
                            ${article.summary ? `<div class="search-result-summary">${highlightedSummary}</div>` : ''}
                            <div class="search-result-meta">
                                <div class="search-result-meta-item">
                                    <span class="material-icons" style="font-size: 14px;">visibility</span>
                                    ${views} visualizações
                                </div>
                                <div class="search-result-meta-item">
                                    <span class="material-icons" style="font-size: 14px;">category</span>
                                    ${categoryName}
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            }

            searchResults.classList.add('active');
        }

        function highlightText(text, query) {
            const safeText = escapeHtml(text);
            if (!safeText || !query) return safeText;
            const regex = new RegExp(`(${escapeRegExp(escapeHtml(query))})`, 'gi');
            return safeText.replace(regex, '<strong style="background: #fef3c7; padding: 2px 4px; border-radius: 3px;">$1</strong>');
        }

        window.viewArticle = function(id) {
            window.location.href = `kb_article.php?id=${Number(id || 0)}`;
        };

        window.performGlobalSearch = function() {
            const query = searchInput.value.trim();
            if (query.length >= 2) {
                performSearch(query);
            } else {
                showToast('Digite pelo menos 2 caracteres para buscar', 'info');
            }
        };

        // Enter para buscar
        searchInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                performGlobalSearch();
            }
        });

        // Init
        loadData();
});
