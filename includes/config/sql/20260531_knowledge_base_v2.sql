-- ============================================================
-- Base de Conhecimento v2 — estrutura independente de ticket_types
-- Suporta múltiplas aplicações e hierarquia de categorias
-- ============================================================

-- Aplicações (GLPI, TI Geral, RH, etc.)
CREATE TABLE IF NOT EXISTS kb_applications (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug        VARCHAR(80)  NOT NULL,
    name        VARCHAR(150) NOT NULL,
    description TEXT         DEFAULT NULL,
    icon        VARCHAR(50)  NOT NULL DEFAULT 'apps',
    color       VARCHAR(20)  NOT NULL DEFAULT '#2f86d3',
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    sort_order  INT          NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_kb_app_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Categorias hierárquicas (auto-referente, profundidade ilimitada)
CREATE TABLE IF NOT EXISTS kb_categories (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id INT UNSIGNED DEFAULT NULL,
    parent_id      INT UNSIGNED DEFAULT NULL,
    slug           VARCHAR(150) NOT NULL,
    name           VARCHAR(150) NOT NULL,
    description    TEXT         DEFAULT NULL,
    icon           VARCHAR(50)  NOT NULL DEFAULT 'folder',
    color          VARCHAR(20)  NOT NULL DEFAULT '#6b7280',
    sort_order     INT          NOT NULL DEFAULT 0,
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_kb_cat_app    (application_id),
    KEY idx_kb_cat_parent (parent_id),
    CONSTRAINT fk_kb_cat_app    FOREIGN KEY (application_id) REFERENCES kb_applications(id) ON DELETE CASCADE,
    CONSTRAINT fk_kb_cat_parent FOREIGN KEY (parent_id)      REFERENCES kb_categories(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Artigos
CREATE TABLE IF NOT EXISTS kb_articles (
    id           INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    category_id  INT UNSIGNED   NOT NULL,
    author_id    INT UNSIGNED   NOT NULL,
    title        VARCHAR(255)   NOT NULL,
    slug         VARCHAR(255)   NOT NULL,
    summary      TEXT           DEFAULT NULL,
    content      LONGTEXT       DEFAULT NULL,
    status       ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
    visibility   ENUM('authenticated','admin','public') NOT NULL DEFAULT 'authenticated',
    featured     TINYINT(1)     NOT NULL DEFAULT 0,
    views        INT UNSIGNED   NOT NULL DEFAULT 0,
    helpful_yes  INT UNSIGNED   NOT NULL DEFAULT 0,
    helpful_no   INT UNSIGNED   NOT NULL DEFAULT 0,
    published_at DATETIME       DEFAULT NULL,
    created_at   DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_kb_art_cat      (category_id),
    KEY idx_kb_art_author   (author_id),
    KEY idx_kb_art_status   (status),
    KEY idx_kb_art_featured (featured),
    FULLTEXT KEY ft_kb_art_search (title, summary, content),
    CONSTRAINT fk_kb_art_cat FOREIGN KEY (category_id) REFERENCES kb_categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tags (cross-aplicação)
CREATE TABLE IF NOT EXISTS kb_tags (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(80)  NOT NULL,
    slug        VARCHAR(80)  NOT NULL,
    usage_count INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uk_kb_tag_slug (slug),
    UNIQUE KEY uk_kb_tag_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Artigo ↔ Tag (N:N)
CREATE TABLE IF NOT EXISTS kb_article_tags (
    article_id INT UNSIGNED NOT NULL,
    tag_id     INT UNSIGNED NOT NULL,
    PRIMARY KEY (article_id, tag_id),
    CONSTRAINT fk_kb_at_article FOREIGN KEY (article_id) REFERENCES kb_articles(id) ON DELETE CASCADE,
    CONSTRAINT fk_kb_at_tag     FOREIGN KEY (tag_id)     REFERENCES kb_tags(id)      ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Anexos (substitui imagens/ inline)
CREATE TABLE IF NOT EXISTS kb_attachments (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    article_id    INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name   VARCHAR(255) NOT NULL,
    mime_type     VARCHAR(100) DEFAULT NULL,
    file_size     INT UNSIGNED DEFAULT NULL,
    uploaded_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_kb_att_article (article_id),
    CONSTRAINT fk_kb_att_article FOREIGN KEY (article_id) REFERENCES kb_articles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Feedback "foi útil?" (único por usuário por artigo)
CREATE TABLE IF NOT EXISTS kb_feedback (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    article_id INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED DEFAULT NULL,
    vote       ENUM('yes','no') NOT NULL,
    created_at DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_kb_fb_user_art (user_id, article_id),
    KEY idx_kb_fb_article (article_id),
    CONSTRAINT fk_kb_fb_article FOREIGN KEY (article_id) REFERENCES kb_articles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ============================================================
-- Dados iniciais
-- ============================================================

INSERT IGNORE INTO kb_applications (slug, name, description, icon, color, sort_order) VALUES
    ('glpi',     'GLPI',     'Base de conhecimento do sistema de chamados',       'support_agent', '#2f86d3', 1),
    ('ti-geral', 'TI Geral', 'Procedimentos gerais de TI: VPN, e-mail, rede',    'computer',      '#7c3aed', 2);

-- Categorias raiz para GLPI
INSERT IGNORE INTO kb_categories (application_id, parent_id, slug, name, icon, color, sort_order)
SELECT a.id, NULL, 'chamados', 'Chamados', 'inbox', '#2f86d3', 1
FROM kb_applications a WHERE a.slug = 'glpi' LIMIT 1;

INSERT IGNORE INTO kb_categories (application_id, parent_id, slug, name, icon, color, sort_order)
SELECT a.id, NULL, 'usuarios-e-acessos', 'Usuários e Acessos', 'manage_accounts', '#059669', 2
FROM kb_applications a WHERE a.slug = 'glpi' LIMIT 1;

INSERT IGNORE INTO kb_categories (application_id, parent_id, slug, name, icon, color, sort_order)
SELECT a.id, NULL, 'formularios', 'Formulários', 'dynamic_form', '#d97706', 3
FROM kb_applications a WHERE a.slug = 'glpi' LIMIT 1;

-- Categorias raiz para TI Geral
INSERT IGNORE INTO kb_categories (application_id, parent_id, slug, name, icon, color, sort_order)
SELECT a.id, NULL, 'vpn-acesso-remoto', 'VPN e Acesso Remoto', 'vpn_key', '#7c3aed', 1
FROM kb_applications a WHERE a.slug = 'ti-geral' LIMIT 1;

INSERT IGNORE INTO kb_categories (application_id, parent_id, slug, name, icon, color, sort_order)
SELECT a.id, NULL, 'impressoras', 'Impressoras', 'print', '#dc2626', 2
FROM kb_applications a WHERE a.slug = 'ti-geral' LIMIT 1;

INSERT IGNORE INTO kb_categories (application_id, parent_id, slug, name, icon, color, sort_order)
SELECT a.id, NULL, 'email-corporativo', 'E-mail Corporativo', 'email', '#0891b2', 3
FROM kb_applications a WHERE a.slug = 'ti-geral' LIMIT 1;
