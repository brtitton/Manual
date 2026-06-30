# Análise Técnica Completa — GLPI/Helpdesk Cohab

> **Data:** 16/06/2026  
> **Escopo:** código-fonte do projeto em `C:/laragon/www/glpi`  
> **Objetivos:** identificar bugs, código duplicado, falhas de segurança, gargalos de performance, sugerir estrutura MVC e gerar documentação técnica.  
> **Nenhum arquivo foi alterado.**

---

## Sumário Executivo

O projeto é um sistema de helpdesk monolítico em PHP, com grande volume de código legado acumulado. Foram identificados **43 bugs**, **30 padrões de código duplicado**, dezenas de vulnerabilidades de segurança e vários gargalos de performance no MySQL. A arquitetura atual mistura lógica, SQL, HTML e JS em poucos arquivos grandes, dificultando manutenção e evolução.

As prioridades recomendadas são:

1. **Segurança:** corrigir XSS, CSRF ausente, SQLi e exposição de segredos.
2. **Performance:** paginar listagens, criar índices e remover `LIKE '%x%'`.
3. **Bugs críticos:** retirar alterações de schema do runtime e corrigir tratamento de IP/spoofing.
4. **MVC:** iniciar migração incremental com `app/`, mantendo wrappers legados.
5. **Código duplicado:** centralizar conexão, e-mail, usuário logado, CSRF e histórico de chamados.

---

## 1. Bugs Encontrados

Foram identificados **43 bugs** classificados por severidade:

| Severidade | Quantidade |
|------------|-----------|
| Crítica | 5 |
| Alta | 10 |
| Média | 20 |
| Baixa | 8 |
| **Total** | **43** |

### 1.1 Críticos

| # | Arquivo | Problema |
|---|---------|----------|
| 1 | `openticket.php` | Executa `ALTER TABLE`, `CREATE TABLE` e `INSERT` de tipos padrão em **runtime**. Isso equivale a migration no request: pode travar, falhar em réplicas e expor schema. |
| 2 | `includes/security.php` | `security_client_ip()` confia cegamente em `HTTP_X_FORWARDED_FOR`/`HTTP_CLIENT_IP` sem validar proxies confiáveis. Permite **spoofing de IP**, invalidando lock de login, auditoria e blacklist. |
| 3 | `includes/api/admin/api_admin_terminal.php` | Retorna HTML dentro de JSON e expõe dados sensíveis de usuários. |
| 4 | `includes/api/notificacoes/admin_announcements_create.php` | `target_type` sem whitelist; `target_user_id` pode ser `null` em campo `INT` (erro em strict mode). |
| 5 | `includes/api/chamados/v2_list.php` | Concatena `$userId` direto em query (`WHERE c.usuario_id = ' . $userId`) em vez de prepared statement. |

### 1.2 Altos

| # | Arquivo | Problema |
|---|---------|----------|
| 6 | `chamados.php` | Chat/feedback insere mensagens no banco sem sanitização HTML. |
| 7 | `includes/js/chamados.js` | `innerHTML` com e-mails sem escape → **XSS DOM**. |
| 8 | `notify.php` | `die("Erro..." . $e->getMessage())` expõe detalhes internos do banco. |
| 9 | `includes/api/notificacoes/listar.php` | `LIMIT/OFFSET` concatenados na query. |
| 10 | `includes/api/admin/email_imports_list.php` | `$status` inserido via `$conn->quote()`; falta prepared statement e whitelist. |
| 11 | `includes/api/admin/admin_technical_catalogs.php` | Importação CSV sem transação; delimitador fixo `;`. |
| 12 | `includes/api/kb/sugestoes_chamado.php` | Subquery pode retornar `NULL` e anular filtro. |
| 13 | `includes/api/admin/database_dump_compare.php` | Ação `download` é GET e valida CSRF por `$_POST`; possível CSRF de download. |
| 14 | `kb_article.php` | Usa sanitização própria mais fraca em vez de `app_purify_html()`. |
| 15 | `redefinir_senha.php` | Carrega `includes/debug_console.php` em produção. |

### 1.3 Médios e Baixos

- `gerar_senha.php` sem CSRF e com política de senha inconsistente (8 vs 10 caracteres).
- `Index.php` chama `header()` e `ini_set` após `session_start()` (risco de headers já enviados).
- `includes/security.php` dispara queries de banco a cada request só para ler timeout/timezone.
- `profile.php` não valida se caminho de foto está dentro de `uploads/usuarios/`.
- `includes/js/admin.js` usa `Math.random()` para UIDs (não criptográfico).
- `relatorios.php` exporta Excel como blob HTML falso (`.xls` inválido).
- `includes/api/usuarios/upload_profile_photo.php` não valida `user_id > 0`.
- Vários `ALTER TABLE`/`CREATE TABLE IF NOT EXISTS` espalhados em runtime.

---

## 2. Código Duplicado

Foram identificados **30 padrões** de duplicação. Os principais:

### 2.1 PHP

| Padrão | Ocorrências | Sugestão |
|--------|-------------|----------|
| `new Database(); $conn = $db->getConnection();` | Centenas | Helper `app_db_connection()` ou singleton |
| Envio de e-mail com PHPMailer | 3 arquivos | Centralizar em `SystemMailer::send()` |
| Query de usuário logado | 10+ páginas | `Permissions::currentUser()` |
| Geração/validação de CSRF | várias | Usar `security_csrf_token()` / `security_require_csrf_json()` |
| Insert em `atualizacoes_chamado` | 4 arquivos | `TicketHistory::addSystemMessage()` |
| `salvarOuAtualizarNotificacao` | 3 APIs | `NotificationRepository` |
| `ensureSchema` em runtime | 7 classes | `SchemaManager` ou migration única |
| `SHOW COLUMNS FROM ticket_types` | 6 arquivos | `SchemaManager::columnExists()` |
| Lógica de visibilidade de tipo | 2 arquivos | `Permissions::ticketTypeVisibleForUser()` |
| Upload/anexo de chamado | 2 arquivos | `TicketAttachment` |
| Sanitização KB | 2 funções | Usar `app_purify_html()` |
| Comparadores DB | 2 classes | `AbstractDatabaseComparator` |
| Exportadores ZIP | 2 classes | `ZipArchiveExporter` base |
| Abertura de chamado | 4 lugares | `TicketService::create()` |
| Permissões de chamado | várias APIs | `Permissions::currentTicketContext()` |

### 2.2 JavaScript

| Padrão | Ocorrências | Sugestão |
|--------|-------------|----------|
| `escapeHtml` | 10+ arquivos | Exportar de `window.AdminShared` |
| Sidebar toggle (`updateBtnPosition`) | 8 arquivos | Usar apenas `includes/js/sidebar.js` |
| Helpers de fetch/CSRF | 4 arquivos | `includes/js/fetch-helpers.js` |
| `showToast` wrapper | 2 arquivos | Usar `window.showToast` global |
| Diálogo de confirmação | 2 funções | Consolidar em `confirm-dialog.js` |
| KB admin vs usuário | 3 arquivos | `includes/js/kb-shared.js` |

### 2.3 SQL/Schema

- `db_install.sql` desatualizado em relação às migrations.
- Schema runtime duplicado entre migrations e código PHP (`SHOW COLUMNS`, `CREATE TABLE`).

---

## 3. Segurança (OWASP)

### 3.1 Resumo por categoria

| Categoria | Risco | Onde |
|-----------|-------|------|
| A01: Broken Access Control | Médio/Alto | APIs que não validam propriedade do recurso; visibilidade de tipos duplicada. |
| A02: Cryptographic Failures | Médio | `senha_chamado.php` usa `md5()` para senhas; tokens com `mt_rand()`; `SLA_CRON_TOKEN` fallback fraco. |
| A03: Injection | Alto | Concatenações SQL em APIs e páginas; `ALTER TABLE` em runtime. |
| A04: Insecure Design | Alto | Schema em runtime; debug console em produção. |
| A05: Security Misconfiguration | Médio | `debug_console.php` em produção; headers configurados depois de `session_start()`. |
| A06: Vulnerable Components | Baixo | PHPMailer incluído manualmente; manter atualizado. |
| A07: ID/Auth Failures | Médio | IP spoofing via headers; `upload_profile_photo.php` não valida `user_id`. |
| A08: Data Integrity Failures | Médio | CSRF ausente em `gerar_senha.php`, exportação CSV e download de dump. |
| A09: Security Logging Failures | Baixo | Logs de erro podem expor detalhes (`notify.php`). |
| A10: SSRF | Baixo | `N8nClient` e `AutomationEngine` fazem requisições HTTP para URLs configuráveis; validar allowlist. |

### 3.2 Vulnerabilidades principais

| # | Problema | Arquivos | Correção |
|---|----------|----------|----------|
| 1 | **XSS refletido/ armazenado** — saídas sem escape | `chamados.php`, `includes/js/chamados.js`, `kb_article.php` | Usar `e()` / `app_purify_html()` e `textContent` no JS. |
| 2 | **SQL Injection** — concatenação de valores | `v2_list.php`, `email_imports_list.php`, `notificacoes/listar.php`, `chamados.php` | Prepared statements completos. |
| 3 | **CSRF ausente** | `gerar_senha.php`, `relatorios.php`, `database_dump_compare.php` | Adicionar token e validar. |
| 4 | **Spoofing de IP** | `includes/security.php` | Validar headers apenas de proxies confiáveis. |
| 5 | **Exposição de segredos** | credenciais removidas recentemente para `.env`/vhost | Continuar auditando; nunca hardcode. |
| 6 | **Upload inseguro** | `openticket.php`, `chamados.php`, `upload_profile_photo.php`, `kb/upload_anexo.php` | Validar MIME/extensão, renomear, restringir pasta. |
| 7 | **Hash fraco** | `senha_chamado.php` (`md5`) | Substituir por `password_hash/verify`. |
| 8 | **Debug em produção** | `redefinir_senha.php`, `notify.php`, `profile.php` | Tornar `debug_console.php` condicional a ambiente dev. |
| 9 | **Schema em runtime** | `openticket.php`, `ticket_types_api.php`, classes `ensureSchema` | Mover para migrations SQL versionadas. |
| 10 | **SSRF potencial** | `N8nClient.php`, `AutomationEngine.php` | Validar URLs contra allowlist. |

---

## 4. Performance MySQL

### 4.1 Principais gargalos

| # | Problema | Onde | Impacto |
|---|----------|------|---------|
| 1 | Listagem de chamados sem paginação | `chamados.php:680` | Carrega todo histórico na memória |
| 2 | N+1 em formulários dinâmicos | `chamados.php:749-814` | Uma query por chamado |
| 3 | `LIKE '%texto%'` bilateral | BI, usuários, KB, audit logs | Full scan em campos texto |
| 4 | Funções em colunas indexadas | `UPPER(status)`, `DATE(data_criacao)`, `LOWER(email)` | Impede uso de índices |
| 5 | `SELECT *` em tabelas grandes | `chamados.php`, `atualizacoes_chamado`, `email_imports` | Trafega dados desnecessários |
| 6 | Índices ausentes | `chamados.data_criacao`, `notifications.user_id`, `audit_logs.created_at` | Queries lentas |
| 7 | Tipos inconsistentes | `unsigned` vs não-unsigned; `latin1` em algumas tabelas | Joins ineficientes |
| 8 | Ausência de `EXPLAIN` automatizado | `PerformanceProfiler` | Dificulta detectar regressões |

### 4.2 Índices sugeridos

```sql
KEY idx_chamados_status_data (status, data_criacao);
KEY idx_chamados_user_status_data (usuario_id, status, data_criacao);
KEY idx_chamados_tech_status_data (atendente_id, status, data_criacao);
KEY idx_notifications_user_read (user_id, deleted_at, is_read, created_at);
KEY idx_audit_created_action (created_at, action);
KEY idx_perf_created_route (created_at, route);
KEY idx_usuarios_ativo_nome (ativo, nome);
KEY idx_kb_art_published (published_at);
KEY idx_dyn_forms_type_motive_active (ticket_type_id, ticket_motive_id, is_active);
```

### 4.3 Índices redundantes a remover

- `usuarios.idx_email` (já existe `UNIQUE KEY email`).
- `usuarios.idx_usuario` (já existe `UNIQUE KEY usuario`).
- `tokens_recuperacao.idx_token` (já existe `UNIQUE KEY token`).

### 4.4 Recomendações imediatas

1. Implementar paginação na listagem principal.
2. Trocar `LIKE '%x%'` por `FULLTEXT` onde já existem índices.
3. Normalizar caixa de status/urgência/prioridade no insert para remover `UPPER()/LOWER()`.
4. Substituir `DATE(col)` no `WHERE` por intervalos de datas.
5. Selecionar apenas colunas necessárias.
6. Adicionar `EXPLAIN` no `PerformanceProfiler` para queries lentas.

---

## 5. Proposta de Estrutura MVC

### 5.1 Diagnóstico atual

A arquitetura atual é **procedural/legada com classes utilitárias**. Arquivos grandes misturam autenticação, SQL, HTML, JS e lógica de negócio. Exemplos:

- `openticket.php` (~2.942 linhas)
- `chamados.php` (~1.910 linhas)
- `admin.php` (~1.440 linhas)
- `analytic.php` (~1.245 linhas)

### 5.2 Estrutura proposta

Criar uma pasta `app/` convivendo com o legado. Arquivos antigos viram **wrappers finos** que delegam para o novo router.

```
glpi/
├── app/
│   ├── Core/               # Router, Request, Response, View, Controller, Session
│   ├── Http/
│   │   ├── Controllers/    # HomeController, ChamadoController, AdminController...
│   │   └── Middleware/     # RequireLogin, RequireCsrf, RequireAdmin
│   ├── Models/             # Usuario, Chamado, ChamadoRepository...
│   ├── Services/           # AuthService, ChamadoService, NotificacaoService
│   ├── Views/              # Templates PHP puros
│   └── helpers.php
├── routes/
│   ├── web.php
│   └── api.php
├── bootstrap.php
├── public/                 # DocumentRoot futuro
├── includes/               # LEGADO (mantido)
├── database/migrations/    # Mantido
└── composer.json           # Autoload PSR-4
```

### 5.3 Estratégia de migração gradual

1. **Fase 0 — Fundação:** autoload PSR-4, `bootstrap.php`, `app/Core/`, rotas.
2. **Fase 1 — Piloto:** migrar `home.php` e `logout.php`.
3. **Fase 2 — APIs pequenas:** `get_motivos.php`, `check_ip.php`.
4. **Fase 3 — Domínios maiores:** `chamados.php`, `openticket.php`, `profile.php`, `kb.php`.
5. **Fase 4 — Admin e relatórios:** `admin.php`, `relatorios.php`, `analytic.php`.
6. **Fase 5 — Public:** mover entrypoint para `public/`.

### 5.4 Padrões

- `declare(strict_types=1);`
- Tipar parâmetros e retornos.
- Controllers recebem `Request` e retornam `Response`.
- Models encapsulam SQL; controllers/views nunca fazem query direta.
- Views usam `e()` para escape.
- Middleware centraliza auth, CSRF e permissões.

---

## 6. Plano de Ação Recomendado

### Fase 1 — Segurança crítica (1–2 semanas)

- [ ] Remover `ALTER TABLE`/`CREATE TABLE` de runtime e aplicar migration consolidada.
- [ ] Corrigir `security_client_ip()` para validar proxies confiáveis.
- [ ] Adicionar CSRF em `gerar_senha.php`, exportação CSV e download de dump.
- [ ] Substituir concatenações SQL por prepared statements nas APIs críticas.
- [ ] Trocar `md5()` por `password_hash/verify` em `senha_chamado.php`.
- [ ] Remover `debug_console.php` de páginas de produção.
- [ ] Corrigir XSS DOM em `chamados.js`.

### Fase 2 — Performance (1–2 semanas)

- [ ] Paginar listagem principal de chamados.
- [ ] Criar índices compostos sugeridos.
- [ ] Normalizar caixa de dados no insert (status, urgência, prioridade).
- [ ] Substituir `LIKE '%x%'` por `FULLTEXT`.
- [ ] Selecionar colunas específicas em queries pesadas.
- [ ] Adicionar `EXPLAIN` no profiler.

### Fase 3 — Centralização de código duplicado (2–3 semanas)

- [ ] Criar `app_db_connection()` / cachear `Database::getConnection()`.
- [ ] Migrar envio de e-mail para `SystemMailer::send()`.
- [ ] Criar `Permissions::currentUser()`.
- [ ] Criar `TicketService::create()`.
- [ ] Criar `SchemaManager`.
- [ ] Criar `includes/js/fetch-helpers.js` e consolidar `escapeHtml`.

### Fase 4 — Migração MVC ( contínua )

- [ ] Fase 0: `app/Core/`, rotas, `bootstrap.php`.
- [ ] Fase 1: `home.php` e `logout.php`.
- [ ] Fase 2: APIs pequenas.
- [ ] Fase 3: domínios maiores.
- [ ] Fase 4: admin e relatórios.
- [ ] Fase 5: `public/`.

---

## 7. Documentação Técnica Existente e Recomendada

### 7.1 Documentação existente

- `CLAUDE.md` — regras visuais e padrões de frontend.
- `AGENTS.md` — instruções para agentes de código.
- `docs/procedimentos/*.html` — procedimentos de uso do sistema.
- `docs/procedimentos/deploy_producao_glpi.md` — passo a passo de deploy.
- `database/migrations/` — migrations SQL versionadas.

### 7.2 Documentação recomendada a criar

- `docs/ARQUITETURA.md` — visão geral da arquitetura e fluxos principais.
- `docs/SEGURANCA.md` — política de segurança, OWASP, rotação de segredos.
- `docs/PERFORMANCE.md` — índices, queries lentas, profiling.
- `docs/API.md` — contratos dos endpoints principais.
- `docs/MIGRACAO_MVC.md` — guia passo a passo da migração.

---

## 8. Conclusão

O projeto funciona, mas apresenta dívidas técnicas significativas em segurança, performance e organização. A boa notícia é que a maioria dos problemas pode ser corrigida de forma incremental, sem reescrever tudo. A priorização deve ser:

1. **Segurança crítica** (runtime schema, SQLi, XSS, CSRF, IP spoofing).
2. **Performance** (paginação, índices, FULLTEXT).
3. **Código duplicado** (conexão, e-mail, usuário, CSRF).
4. **MVC** (migração gradual por domínio).

A abordagem incremental permite entregar valor a cada etapa, reduzindo risco e mantendo o sistema operacional durante as mudanças.
