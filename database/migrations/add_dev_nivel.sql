-- =====================================================
-- Adicionar nível 'dev' ao ENUM de usuarios
-- Data: 2026-05-31
-- =====================================================

-- Verificar níveis atuais
SELECT DISTINCT nivel FROM usuarios;

-- Adicionar 'dev' ao ENUM
ALTER TABLE usuarios
MODIFY COLUMN nivel ENUM('admin','tecnico','usuario','dev') NOT NULL DEFAULT 'usuario';

-- Confirmar mudança
SHOW COLUMNS FROM usuarios LIKE 'nivel';
