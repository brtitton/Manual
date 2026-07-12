# AGENTS.md — GLPI/Helpdesk Cohab

> Instruções para agentes de código que trabalham neste projeto.
> Leia também o `CLAUDE.md` para regras visuais e padrões de frontend.

---

## 1. Identidade e escopo

- Este é um **sistema de helpdesk/chamados inspirado no GLPI**, mas não é o GLPI oficial.
- Priorize **mudanças mínimas e seguras**. Não refatore código legado sem necessidade clara.
- Sempre valide o impacto em produção antes de alterar schema, configurações ou segredos.

---

## 2. Stack tecnológico

| Camada | Tecnologia |
|--------|------------|
| Backend | PHP 8.3 (desenvolvimento), compatível com PHP 8.1+ (produção) |
| Banco de dados | MySQL 8.0 |
| Frontend | Bootstrap 4/5 + CSS/JS customizado |
| Servidor local | Windows + Laragon + Apache |
| Servidor produção | Ubuntu 22.04 + Apache/Nginx + PHP 8.1/8.4 + MySQL 8.0 |
| Containerização | Docker como opção futura (ainda não implementado) |
| Dependências | Composer (`phpoffice/phpspreadsheet`) |

> ⚠️ **Atenção:** produção ainda usa PHP 8.1. Evite recursos exclusivos do PHP 8.3 (constantes tipadas, métodos dinâmicos de classe, etc.). Use PHP 8.3 apenas no Laragon para desenvolvimento e lint.

---

## 3. Idioma

- **Código, variáveis, funções, comentários e documentação em português.**
- Nomes de classes já existentes em inglês (`Auth`, `Database`, `Permissions`, etc.) devem ser mantidos para compatibilidade.
- Novas classes podem usar inglês técnico quando for um padrão do projeto (ex.: `N8nClient`, `AutomationEngine`).

---

## 4. Convenções de código PHP

### 4.1 Novos arquivos

```php
<?php
declare(strict_types=1);

// ...
```

### 4.2 Tipagem

- Declare tipos de parâmetros e retorno sempre que possível.
- Use `?string`, `int`, `bool`, `array`, `PDO`.
- Evite `mixed` e `any` a menos que seja inevitável.

```php
function buscarUsuarioPorId(PDO $conn, int $id): ?array
{
    // ...
}
```

### 4.3 Estilo

- Baseado no PSR-12, respeitando o estilo existente.
- Use `snake_case` para funções e variáveis em português.
- Use `PascalCase` para classes.
- Use `SCREAMING_SNAKE_CASE` para constantes.
- Prefira `??` e `?:` ao invés de `isset()` longos.
- Use prepared statements para toda interação com o banco.

### 4.4 O que evitar

- Funções extintas: `mysql_*`, `ereg_*`, `split()`, `create_function()`.
- `eval()`, `assert()`, `exec()`, `shell_exec()`, `passthru()` sem justificativa e revisão explícita.
- Acesso direto a `$_GET`/`$_POST` sem validação/sanitização.
- `echo` de variáveis sem escape HTML.

---

## 5. Segurança OWASP

### 5.1 Entrada do usuário

- Sempre valide tipo, tamanho e formato antes de usar.
- Use `filter_input()` ou cast explícito `(int)`, `(string)`, `(bool)`.
- Rejeite valores inesperados; nunca assuma que o frontend enviou dados corretos.

### 5.2 SQL Injection

- **Sempre use prepared statements.**

```php
$stmt = $conn->prepare("SELECT * FROM usuarios WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $id]);
```

- Nunca concatene valores diretamente em queries, mesmo para campos numéricos.

### 5.3 XSS

- Escape toda saída HTML com `e()` (helper do projeto) ou `htmlspecialchars()`.

```php
<input value="<?= e($nome) ?>">
```

- Para HTML rico (Base de Conhecimento), use `app_purify_html()`.
- Nunca use `echo $_GET['x']` diretamente.

### 5.4 CSRF

- Todo formulário e toda requisição de API que altera estado deve incluir token CSRF.
- No backend, valide com `security_validate_csrf($token)`.

```html
<input type="hidden" name="csrf_token" value="<?= e(security_csrf_token()) ?>">
```

### 5.5 Credenciais e segredos

- **Nunca hardcode senhas, tokens ou chaves.**
- Use variáveis de ambiente via `app_env()` ou `$_SERVER`.
- Configure no vhost Apache (produção) ou no `.env` (local).
- Veja `.env.example` para a lista de variáveis esperadas.

### 5.6 Sessões

- Sessões são gerenciadas por `security_start_session()`.
- Cookie de sessão: `httponly`, `secure` (quando HTTPS), `SameSite=Lax`, modo estrito.
- Timeout de inatividade configurável no painel admin (`session_idle_timeout_seconds`).
- Após timeout, a sessão é destruída e o usuário deve logar novamente.

### 5.7 Uploads

- Valide extensão, MIME e tamanho antes de aceitar.
- Armazene fora do DocumentRoot quando possível (pasta `uploads/` já configurada).
- Nunca confie apenas no `$_FILES['type']` enviado pelo cliente.
- Renomeie arquivos para evitar execução (ex.: hash + extensão controlada).

### 5.8 Cabeçalhos de segurança

- `security_apply_headers()` adiciona:
  - `X-Content-Type-Options: nosniff`
  - `X-Frame-Options: SAMEORIGIN`
  - `Referrer-Policy: strict-origin-when-cross-origin`
  - `Permissions-Policy`
  - `Strict-Transport-Security` (quando HTTPS)

---

## 6. Organização de diretórios

```
/                      → páginas públicas (Index.php, home.php, admin.php...)
includes/classes/      → classes PHP (modelos, utilitários, integrações)
includes/api/          → endpoints de API (autenticação, admin, chamados, KB...)
includes/config/       → configurações (sem segredos hardcoded)
includes/js/           → scripts frontend
includes/css/          → estilos
includes/partials/     → componentes PHP reutilizáveis
includes/logs/         → logs da aplicação (permissão de escrita)
includes/exports/      → arquivos exportados (permissão de escrita)
includes/backups/      → backups automáticos (permissão de escrita)
database/migrations/   → migrations SQL versionadas
uploads/               → anexos e avatares (permissão de escrita)
backup/                → backups manuais/agendados
```

---

## 7. Ambientes de desenvolvimento

### 7.1 Laragon (Windows)

- Use a versão PHP 8.3 disponível em `C:/laragon/bin/php/`.
- DocumentRoot do projeto: `C:/laragon/www/glpi`.
- Banco local MySQL/MariaDB via Laragon.
- Arquivo `.env` na raiz para variáveis locais (não commitar).

### 7.2 Docker (futuro)

Caso seja criado um ambiente Docker, usar a imagem base:

```dockerfile
FROM php:8.3-apache
# Instalar extensões: pdo_mysql, mysqli, gd, zip, mbstring
```

Serviços sugeridos:

- `app`: PHP 8.3 + Apache
- `db`: MySQL 8.0
- `phpmyadmin` (opcional, apenas local)

---

## 8. Variáveis de ambiente obrigatórias

Veja `.env.example` para o formato completo. Principais:

| Variável | Descrição |
|----------|-----------|
| `GLPI_DB_HOST` | Host do MySQL |
| `GLPI_DB_NAME` | Nome do banco |
| `GLPI_DB_USER` | Usuário do banco |
| `GLPI_DB_PASS` | Senha do banco |
| `GLPI_SMTP_HOST` | Servidor SMTP |
| `GLPI_SMTP_PORT` | Porta SMTP |
| `GLPI_SMTP_USER` | Usuário SMTP |
| `GLPI_SMTP_PASS` | Senha SMTP |
| `GLPI_N8N_API_TOKEN` | Token de integração com n8n |
| `GLPI_N8N_ENCRYPTION_KEY` | Chave de criptografia do n8n |

---

## 9. Banco de dados

- Tabela principal de chamados: `chamados`.
- Schema deve ser alterado apenas via migrations SQL em `database/migrations/`.
- Nomeie migrations com data: `YYYYMMDD_descricao.sql`. Quando houver mais de uma migration no mesmo dia, use `YYYYMMDD_N_descricao.sql` (onde `N` é um sequencial, ex.: `20260712_1_ticket_types_catalog.sql`).
- Sempre crie um script de verificação antes de aplicar alterações destrutivas.

---

## 10. Frontend

- Use Bootstrap para layout, grids, botões e modais.
- Siga as regras visuais do `CLAUDE.md`:
  - Botões primários usam `var(--custom-gradient)`.
  - Nunca hardcode `#2f86d3`.
  - Use `showToast()` para mensagens.
  - Use `confirmDialog()` para confirmações.
- Use `e()` no PHP para escapar conteúdo dinâmico.
- Todo formulário que altera dados deve incluir CSRF token.

---

## 11. Proibições e cuidados

- ❌ Nunca commitar `.env`, `database.local.php` ou arquivos com segredos.
- ❌ Nunca expor dumps de banco (`*.sql`) na raiz pública.
- ❌ Não alterar diretamente schema sem migration.
- ❌ Não remover pastas `uploads/`, `backup/`, `includes/logs/`, `includes/exports/`, `includes/backups/` sem garantir backup.
- ✅ Sempre testar sintaxe com `php -l` antes de finalizar.
- ✅ Sempre verificar se a alteração funciona em PHP 8.1 (produção) e 8.3 (local).

---

## 12. Workflow recomendado

1. Leia `CLAUDE.md` e este `AGENTS.md` antes de editar.
2. Entenda o objetivo e faça a menor alteração possível.
3. Valide entradas, escape saídas e proteja contra CSRF.
4. Teste localmente no Laragon com PHP 8.3.
5. Verifique sintaxe: `php -l arquivo.php`.
6. Atualize `composer.json` se adicionar dependências.
7. Documente mudanças importantes em `docs/procedimentos/` quando aplicável.

---

## 13. Contato e responsabilidades

- Desenvolvedor principal: Philippe Oliveira.
- Ambiente de produção: `https://ti.cohab.mg.gov.br/glpi/`.
- Dúvidas sobre segredos SMTP: equipe de e-mail responsável.
- Dúvidas sobre infraestrutura do servidor: equipe de TI/Suporte.
