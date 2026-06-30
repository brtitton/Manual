-- ============================================================
-- MIGRAÇÃO: Workflow de Chamados
-- Status configuráveis + regras de transição
-- Execução segura: CREATE IF NOT EXISTS apenas
-- ============================================================

-- 1. Tabela de status configuráveis
CREATE TABLE IF NOT EXISTS ticket_statuses (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug          VARCHAR(50)  NOT NULL,
    name          VARCHAR(80)  NOT NULL,
    color         VARCHAR(20)  NOT NULL DEFAULT '#6c757d',
    icon          VARCHAR(50)  NOT NULL DEFAULT 'radio_button_unchecked',
    sort_order    INT UNSIGNED NOT NULL DEFAULT 0,
    is_initial    TINYINT(1)   NOT NULL DEFAULT 0,
    is_final      TINYINT(1)   NOT NULL DEFAULT 0,
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    -- quem pode mover chamado PARA este status (JSON array: ["admin","tecnico","usuario"])
    allowed_roles TEXT         NULL,
    -- usuário comum pode selecionar este status ao criar?
    can_user_open TINYINT(1)   NOT NULL DEFAULT 0,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_ts_slug (slug),
    KEY idx_ts_sort (sort_order),
    KEY idx_ts_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. Regras de transição entre status
CREATE TABLE IF NOT EXISTS ticket_status_transitions (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    from_slug       VARCHAR(50)  NOT NULL,
    to_slug         VARCHAR(50)  NOT NULL,
    allowed_roles   TEXT         NULL,   -- JSON array de roles permitidas
    PRIMARY KEY (id),
    UNIQUE KEY uk_tst_from_to (from_slug, to_slug),
    KEY idx_tst_from (from_slug),
    KEY idx_tst_to   (to_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. Seed: status padrão (apenas se tabela vazia)
INSERT IGNORE INTO ticket_statuses
    (slug, name, color, icon, sort_order, is_initial, is_final, is_active, allowed_roles, can_user_open)
VALUES
    ('aberto',      'Aberto',        '#3b82f6', 'inbox',               1,  1, 0, 1, '["admin","tecnico","usuario"]', 1),
    ('em_andamento','Em Andamento',  '#f59e0b', 'pending',             2,  0, 0, 1, '["admin","tecnico"]',           0),
    ('aguardando',  'Aguardando',    '#8b5cf6', 'hourglass_empty',     3,  0, 0, 1, '["admin","tecnico"]',           0),
    ('agendado',    'Agendado',      '#06b6d4', 'event',               4,  0, 0, 1, '["admin","tecnico"]',           0),
    ('resolvido',   'Resolvido',     '#10b981', 'check_circle',        5,  0, 1, 1, '["admin","tecnico"]',           0),
    ('cancelado',   'Cancelado',     '#ef4444', 'cancel',              6,  0, 1, 1, '["admin","tecnico","usuario"]', 0);

-- 4. Seed: transições permitidas
INSERT IGNORE INTO ticket_status_transitions (from_slug, to_slug, allowed_roles) VALUES
    -- De Aberto
    ('aberto',       'em_andamento', '["admin","tecnico"]'),
    ('aberto',       'aguardando',   '["admin","tecnico"]'),
    ('aberto',       'agendado',     '["admin","tecnico"]'),
    ('aberto',       'resolvido',    '["admin","tecnico"]'),
    ('aberto',       'cancelado',    '["admin","tecnico","usuario"]'),
    -- De Em Andamento
    ('em_andamento', 'aguardando',   '["admin","tecnico"]'),
    ('em_andamento', 'agendado',     '["admin","tecnico"]'),
    ('em_andamento', 'resolvido',    '["admin","tecnico"]'),
    ('em_andamento', 'cancelado',    '["admin","tecnico"]'),
    ('em_andamento', 'aberto',       '["admin","tecnico"]'),
    -- De Aguardando
    ('aguardando',   'em_andamento', '["admin","tecnico"]'),
    ('aguardando',   'agendado',     '["admin","tecnico"]'),
    ('aguardando',   'resolvido',    '["admin","tecnico"]'),
    ('aguardando',   'aberto',       '["admin","tecnico"]'),
    -- De Agendado
    ('agendado',     'em_andamento', '["admin","tecnico"]'),
    ('agendado',     'aguardando',   '["admin","tecnico"]'),
    ('agendado',     'resolvido',    '["admin","tecnico"]'),
    ('agendado',     'aberto',       '["admin","tecnico"]'),
    -- De Resolvido (reabertura)
    ('resolvido',    'aberto',       '["admin","tecnico","usuario"]'),
    -- De Cancelado (reabertura)
    ('cancelado',    'aberto',       '["admin","tecnico"]');
