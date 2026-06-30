-- =============================================================================
-- Limpeza de keys-fantasma em app_settings
-- =============================================================================
-- Contexto: o antigo configuracoes.php gravava uma "política de senha" em keys
-- pw_* que NENHUM código lê. A validação real de senha usa as keys password_*
-- (grupo 'security'), gravadas pelo accordion "Segurança e política de senha"
-- do admin.php via admin_app_settings.php.
--
-- Estas keys pw_* são, portanto, dados órfãos. Remoção segura.
--
-- Ambiente: executar no DEV e, após validação, em PRODUÇÃO (ver docs/limpeza_dev_para_producao.md).
-- Faça BACKUP da tabela app_settings antes de rodar em produção.
-- =============================================================================

DELETE FROM `app_settings`
WHERE `setting_key` IN (
    'pw_min_length',
    'pw_require_upper',
    'pw_require_number',
    'pw_require_special',
    'pw_expiry_days',
    'pw_max_attempts'
);

-- Verificação (deve retornar 0 linhas):
-- SELECT setting_key FROM app_settings WHERE setting_key LIKE 'pw\_%';
