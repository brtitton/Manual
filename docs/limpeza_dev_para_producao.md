# Limpeza de código e banco — passo a passo para Produção

> **Contexto:** as alterações foram feitas e validadas no ambiente de **desenvolvimento**
> (`localhost/glpi`). Este documento descreve o que precisa ser aplicado em **produção**
> (`ti.cohab.mg.gov.br/glpi`). Faça **backup do banco e dos arquivos** antes de qualquer passo.

Data: 14/06/2026

---

## 1. Código (já versionado — vem junto no deploy/git)

Estas mudanças são apenas arquivos; ao atualizar o código em produção, já estão aplicadas:

- **Removido** `includes/api/admin/testar_smtp.php` (endpoint órfão; o teste de SMTP vivo é
  `admin_app_settings.php?action=test_smtp`).
- **`includes/api/admin/salvar_configuracoes.php`**: removidas as seções mortas `geral`,
  `smtp` e `senha` (pertenciam ao antigo `configuracoes.php`). Restam `n8n` e `emailticket`.

Nenhuma ação manual em produção para esta parte além de atualizar o código.

---

## 2. Banco — remover keys-fantasma (AÇÃO MANUAL em produção)

As keys `pw_*` em `app_settings` são órfãs (a política de senha real usa `password_*`,
grupo `security`). 

**Passo a passo:**

```sql
-- 1) Backup da tabela
CREATE TABLE app_settings_bkp_20260614 AS SELECT * FROM app_settings;

-- 2) Conferir o que será removido (deve listar até 6 keys)
SELECT setting_key FROM app_settings WHERE setting_key LIKE 'pw\_%';

-- 3) Remover
DELETE FROM app_settings WHERE setting_key IN (
  'pw_min_length','pw_require_upper','pw_require_number',
  'pw_require_special','pw_expiry_days','pw_max_attempts'
);

-- 4) Verificar (deve retornar vazio)
SELECT setting_key FROM app_settings WHERE setting_key LIKE 'pw\_%';
```

Script versionado equivalente: `database/migrations/20260614_cleanup_ghost_settings.sql`.

---

## 3. Camada B — EXECUTADA (banco é a fonte; arquivos viram fallback)

O código foi refatorado para ser **DB-first com fallback de arquivo**. Os SEGREDOS (senha SMTP,
token n8n, encryption_key) agora são lidos do banco (`app_settings`, grupos `smtp`/`n8n`).
Os arquivos `email_config.php`/`n8n_config.php` permanecem apenas como fallback.

### 3.1 O que mudou no código (vem no deploy)
- `SystemMailer` já era DB-first (sem mudança).
- `enviar_email.php` e `enviar_email_simples.php` — agora usam `SystemMailer::getSmtpConfig()`
  (DB-first) em vez dos `define()` crus.
- `TicketPasswordReset::ticket_password_reset_config()` — token e `encryption_key` DB-first.
- `n8n_periodos_usuarios.php` — `api_token` DB-first.

### 3.2 Passo a passo em PRODUÇÃO
1. **Backup** do banco e dos arquivos de config.
2. Atualizar o código (deploy).
3. Rodar a migração de seed (lê os arquivos de produção e grava no banco):
   ```
   php database/migrations/20260614_seed_smtp_n8n_from_files.php
   ```
   É **idempotente** — só grava keys ausentes/vazias. Não sobrescreve o que já existir.
4. Verificar:
   ```sql
   SELECT setting_key FROM app_settings WHERE setting_group IN ('smtp','n8n');
   ```
   Conferir que `smtp_*` e `n8n_api_token`/`n8n_encryption_key` estão presentes.
   **Importante:** confirmar que `n8n_encryption_key` no banco é IDÊNTICO ao do arquivo
   (senão links de redefinição de senha já emitidos param de validar).
5. Testar: enviar e-mail (ex.: abrir chamado) e um reset de senha — ambos devem funcionar.

### 3.3 Esvaziar os arquivos? (opcional, com 1 ressalva)
Os segredos já estão no banco; os arquivos podem ser **reduzidos**, mas **NÃO totalmente
esvaziados**, porque ainda guardam a flag não-secreta `enabled` (e `password_link_ttl`),
lidas como fallback. Recomendado em produção:
- `email_config.php`: pode esvaziar os `define()` de credenciais (o banco assume). Manter o `<?php`.
- `n8n_config.php`: manter `enabled` e os TTLs; pode remover `api_token` e `encryption_key`
  (o banco assume). Ex.: `return ['enabled' => true, 'password_link_ttl_minutes' => 30, 'password_task_limit' => 20];`

> Estes arquivos são `gitignored` — em produção têm os valores reais e não vêm do git.
> Por isso o seed (passo 3) precisa rodar **na produção**, lendo os arquivos de lá.

### 3.4 Blocos "legados" do `admin_app_settings.php`
**Reavaliados: NÃO remover.** O GET sem `?group` e o POST sem `action` ainda alimentam o
accordion "Sessão, ambiente e diagnóstico" (via `admin_server_check.js`). Continuam vivos.

---

## 4. Banco — análise de tabelas (NENHUMA tabela órfã)

Foram auditadas as 52 tabelas cruzando cada nome com o código-fonte. **Todas estão
referenciadas** — não há tabelas mortas para remover. O banco é grande pelo volume de
funcionalidades (KB, formulários dinâmicos, chamados, workflow, automação, auditoria), não
por lixo.

### Candidatas a migração FUTURA (camada C — não remover agora)
Precisam de migração de dados/refatoração antes de qualquer remoção:

| Tabela | Observação |
|---|---|
| ~~`base_conhecimento`~~ | ✓ **MIGRADA e removida** — ver §5. |
| `tokens_recuperacao` (82) vs `ticket_password_resets` (12) | Dois mecanismos de recuperação de senha coexistindo. Avaliar unificação antes de aposentar um. |

Tabelas com 0 linhas (ex.: `email_ticket_imports`, `kb_feedback`, `ticket_satisfaction`,
`automation_*`, `usuario_insignias`) são **features vivas sem dados ainda** — manter.

---

## 5. KB legada (base_conhecimento) — MIGRADA para KB v2

Código (vem no deploy): as sugestões e o botão "Base de Conhecimento" do openticket,
a métrica de Analytics e os relatórios agendados passaram a usar `kb_articles`/`kb_categories`.
A pasta `base_conhecimento/` e o tool `migrar_anexos_kb_legado.php` foram removidos
(o asset `sugestoes_kb.js` foi movido para `includes/js/`).

**Ação em PRODUÇÃO (banco):** rodar, com backup antes, o script que cria cópia de
segurança e remove a tabela legada:
```
mysql ... < database/migrations/20260614_drop_base_conhecimento.sql
```
Depois de validar, a cópia `base_conhecimento_bkp_20260614` pode ser removida.

---

## Resumo de execução em produção

Todas as alterações de banco estão consolidadas em **UM arquivo acumulativo**:
`database/migrations/PRODUCAO_acumulado.sql` (rodar de uma vez, com backup antes).
Os arquivos individuais por mudança ficam como histórico/documentação.

1. [ ] Backup completo (banco + arquivos)
2. [ ] Atualizar o código (automático)
3. [ ] Rodar **`database/migrations/PRODUCAO_acumulado.sql`** (keys-fantasma + KB legada)
4. [ ] (KB) Backup de `uploads/kb_attachments/` e rodar **`php database/migrations/20260614_kb_attachments_por_aplicacao.php`** (organiza anexos existentes em subpastas por aplicação; idempotente)
5. [ ] (Opcional/futuro) Camada B §3 — seed SMTP/n8n e esvaziar credenciais
