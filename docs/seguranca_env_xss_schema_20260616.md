# Ajustes de segurança — variáveis de ambiente, XSS e schema (16/06/2026)

Este documento descreve as alterações aplicadas em 16/06/2026 para:

1. Remover credenciais hardcoded dos arquivos de configuração.
2. Centralizar escape de saídas HTML contra XSS.
3. Consolidar em SQL as alterações de schema que eram executadas em runtime.

---

## 1. Credenciais via variáveis de ambiente

### O que mudou

- `includes/config/email_config.php` não possui mais senha SMTP hardcoded.
- `includes/config/n8n_config.php` não possui mais `api_token` nem `encryption_key` hardcoded.
- `includes/config/database.local.php` teve a senha comentada removida.
- `includes/environment.php` ganhou a função `app_env($key, $default)` para ler variáveis de ambiente de forma padronizada.
- Criado `.env.example` na raiz com todas as variáveis esperadas.

### Como configurar

#### Opção A — variáveis de ambiente do servidor (recomendado)

No Apache/Nginx ou no painel do Laragon, defina as variáveis. Exemplo para Apache (`httpd-vhosts.conf` ou `.htaccess` **não versionado**):

```apache
SetEnv GLPI_ENV producao
SetEnv GLPI_DB_PASS "SUA_SENHA_AQUI"
SetEnv GLPI_SMTP_PASS "SUA_SENHA_SMTP_AQUI"
SetEnv GLPI_N8N_API_TOKEN "TOKEN_N8N_AQUI"
SetEnv GLPI_N8N_ENCRYPTION_KEY "CHAVE_CRIPTOGRAFIA_AQUI"
```

> **Atenção:** nunca versione arquivos `.htaccess` com segredos. Mantenha-os apenas no servidor.

#### Opção B — arquivo `.env` na raiz

```bash
cp .env.example .env
# Edite .env com os valores reais
```

Para que o PHP leia o `.env`, é necessário um carregador. O projeto ainda não usa `vlucas/phpdotenv`; você pode:

- adicionar `vlucas/phpdotenv` via Composer, ou
- carregar manualmente no início de `includes/environment.php` (não recomendado para produção).

A forma mais segura é a **Opção A** (variáveis de ambiente do servidor).

#### Opção C — `includes/config/database.local.php` (não versionado)

Você também pode preencher as variáveis diretamente no array retornado por `database.local.php`:

```php
return [
    'GLPI_ENV' => 'producao',
    'GLPI_DB_PASS' => 'SUA_SENHA_AQUI',
    'GLPI_SMTP_PASS' => 'SUA_SENHA_SMTP_AQUI',
    'GLPI_N8N_API_TOKEN' => 'TOKEN_N8N_AQUI',
    'GLPI_N8N_ENCRYPTION_KEY' => 'CHAVE_CRIPTOGRAFIA_AQUI',
    // ... demais configs
];
```

Este arquivo já está no `.gitignore` e possui `.htaccess` de proteção.

### Prioridade de leitura

A função `app_env()` busca na seguinte ordem:

1. `getenv($key)`
2. `$_SERVER[$key]`
3. `$_ENV[$key]`
4. `includes/config/database.local.php` (qualquer chave)

### Ações obrigatórias após esta alteração

- **Rotacione os segredos expostos**, pois a senha SMTP e o token/chave do n8n estavam visíveis no histórico do repositório.
- Configure as variáveis no ambiente de produção **antes** de fazer deploy.
- Confirme que `email_config.php` e `n8n_config.php` não serão sobrescritos por versões antigas em deploys futuros.

---

## 2. Proteção contra XSS

### O que mudou

- `includes/security.php` ganhou a função `e($texto)` (atalho para `htmlspecialchars`).
- `includes/security.php` ganhou a função `app_purify_html($html)` que usa HTMLPurifier para sanitizar conteúdo HTML rico (ex.: artigos da KB).
- Corrigidas as principais saídas dinâmicas sem escape:
  - `redefinir_senha.php` — mensagem de sucesso.
  - `gerar_senha.php` — mensagem de erro e hash exibido.
  - `includes/api/kb/sugestoes_chamado.php` — conteúdo HTML do artigo.
  - `kb_article.php` — URLs de anexos.
  - `notify.php` — contadores.
  - `profile.php` — contadores.
  - `relatorios.php` — porcentagens usadas em estilos inline.

### Como usar daqui para a frente

Para textos simples:

```php
<?= e($variavel) ?>
```

Para atributos HTML:

```php
<input value="<?= e($valor, ENT_QUOTES) ?>">
```

Para conteúdo HTML rico (KB, descrições formatadas):

```php
<div class="conteudo-html"><?= app_purify_html($conteudo) ?></div>
```

Nunca use `<?= $variavel ?>` diretamente quando o valor pode vir do banco ou do usuário.

---

## 3. Schema consolidado em migration SQL

### O que mudou

Criado o arquivo:

```
database/migrations/20260616_consolida_schema_runtime.sql
```

Ele contém:

- Adição idempotente de colunas via procedure `add_col_if_not_exists`.
- `CREATE TABLE IF NOT EXISTS` para todas as tabelas auxiliares que eram criadas durante requests.
- Índice FULLTEXT para busca em chamados.

### Como aplicar

1. Faça backup do banco.
2. Abra o phpMyAdmin/MySQL Workbench.
3. Selecione o banco `cohab_chamados`.
4. Cole o conteúdo de `database/migrations/20260616_consolida_schema_runtime.sql` e execute.
5. Verifique se não houve erros graves (erros de "coluna já existe" são ignorados automaticamente).

### Próximos passos (após aplicar o SQL)

Os trechos de PHP que ainda fazem `ALTER TABLE`/`CREATE TABLE IF NOT EXISTS` em runtime podem ser removidos em uma atualização futura. Os principais arquivos são:

- `chamados_v2/abrir.php` (linhas ~55–58)
- `openticket.php` (linhas ~353, ~391, ~1054, ~1183)
- `includes/classes/ConfidentialTickets.php` (método `ensureSchema`)
- `includes/classes/ScheduledTasks.php` (método `ensureSchema`)
- `includes/classes/AutomationQueue.php` (método `ensureSchema`)
- `includes/classes/SystemUpdatePreparation.php` (método `ensureSchema`)
- `includes/api/tipos_chamado/ticket_types_api.php` (funções `ensure_*_schema`)
- `includes/api/formularios/admin_dynamic_forms.php` (função `dynamic_forms_schema`)
- `includes/api/formularios/admin_dynamic_form_migrations.php` (função `migration_ensure_schema`)
- `includes/api/chamados/v2_templates.php`
- `includes/api/chamados/v2_satisfaction.php`
- `includes/api/n8n/n8n_email_tickets.php`
- `includes/config/chamados_v2_config.php`
- `includes/scheduled_tickets.php`
- `includes/audit.php`
- `includes/sla.php`
- `includes/security.php` (`security_login_attempts_ensure_table`)

> **Não remova estes trechos antes de aplicar o SQL**, senão colunas/tabelas novas não serão criadas e o sistema pode quebrar.

---

## 4. Resumo dos arquivos alterados

| Arquivo | Alteração |
|---|---|
| `includes/environment.php` | Nova função `app_env()` |
| `includes/config/email_config.php` | Credenciais via `app_env()`, sem hardcoded |
| `includes/config/n8n_config.php` | Token/chave via `app_env()`, sem hardcoded |
| `includes/config/database.local.php` | Senha comentada removida |
| `includes/security.php` | Novas funções `e()` e `app_purify_html()` |
| `redefinir_senha.php` | Escape da mensagem de sucesso |
| `gerar_senha.php` | Escape de erro e hash |
| `includes/api/kb/sugestoes_chamado.php` | Sanitização do conteúdo HTML |
| `kb_article.php` | Escape de URLs de anexos |
| `notify.php` | Escape de contadores |
| `profile.php` | Escape de contadores |
| `relatorios.php` | Escape de porcentagens |
| `.env.example` | Criado |
| `.gitignore` | Permite versionar `.env.example` |
| `database/migrations/20260616_consolida_schema_runtime.sql` | Criado |
| `docs/seguranca_env_xss_schema_20260616.md` | Criado |

---

## 5. Checklist de validação

- [ ] Senha SMTP, token e encryption key do n8n foram rotacionados.
- [ ] Variáveis de ambiente foram configuradas no servidor de produção.
- [ ] `.env.example` foi copiado para `.env` e preenchido em desenvolvimento.
- [ ] A migration SQL foi aplicada no banco de produção.
- [ ] As páginas `redefinir_senha.php`, `gerar_senha.php`, KB e relatórios foram testadas.
- [ ] Envio de e-mail e integração n8n continuam funcionando.
