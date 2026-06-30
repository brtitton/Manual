# Plano de Ação — Segurança

> **Objetivo:** corrigir as vulnerabilidades críticas e altas identificadas na análise técnica.  
> **Prazo estimado:** 1–2 semanas (dependendo da disponibilidade para testes).  
> **Não altere código sem revisar este plano.**

---

## 1. Resumo das vulnerabilidades

| Risco | Severidade | Onde |
|-------|------------|------|
| Schema em runtime (`ALTER`/`CREATE`) | Crítica | `openticket.php`, `ticket_types_api.php`, classes `ensureSchema` |
| Spoofing de IP | Crítica | `includes/security.php` |
| SQL Injection | Alta | `v2_list.php`, `email_imports_list.php`, `notificacoes/listar.php` |
| XSS (DOM e armazenado) | Alta | `chamados.php`, `includes/js/chamados.js`, `kb_article.php` |
| CSRF ausente | Alta | `gerar_senha.php`, `relatorios.php`, `database_dump_compare.php` |
| Hash fraco (`md5`) | Média/Alta | `senha_chamado.php` |
| Debug console em produção | Média | `redefinir_senha.php`, `notify.php`, `profile.php` |
| Uploads sem validação robusta | Média | `openticket.php`, `chamados.php`, `upload_profile_photo.php` |

---

## 2. Tarefas detalhadas

### 2.1 Remover alterações de schema do runtime

**Por que:** executar DDL durante requisições HTTP pode travar o banco, falhar em réplicas e expor schema. O usuário da aplicação em produção não deve ter permissão DDL.

**Arquivos a alterar:**
- `openticket.php` (linhas ~352, ~390, ~1053, ~1182, ~1231)
- `includes/api/tipos_chamado/ticket_types_api.php`
- `chamados_v2/abrir.php`
- `includes/classes/ConfidentialTickets.php`
- `includes/classes/WorkflowEngine.php`
- `includes/classes/TicketHistory.php`
- `includes/classes/AutomationQueue.php`
- `includes/classes/AppSettings.php`
- `includes/classes/SystemCalendar.php`
- `includes/classes/SystemUpdatePreparation.php`
- `includes/classes/ScheduledTasks.php`
- `includes/scheduled_tickets.php`

**Passos:**
1. Verificar se a migration `database/migrations/20260616_consolida_schema_runtime.sql` já foi aplicada em todos os ambientes.
2. Remover todos os `$conn->exec("ALTER TABLE ...")` e `$conn->exec("CREATE TABLE IF NOT EXISTS ...")` do runtime.
3. Substituir chamadas `::ensureSchema($conn)` por validação simples: se a tabela/coluna não existir, logar erro e não criar silenciosamente.
4. Criar migration consolidada final para novas instalações.
5. Testar instalação limpa e upgrade.

**Validação:**
```bash
# Em produção, o usuário do banco NÃO deve ter ALTER/CREATE TABLE no runtime
grep -R "ALTER TABLE" --include="*.php" .
grep -R "CREATE TABLE IF NOT EXISTS" --include="*.php" .
# Resultado esperado: apenas migrations SQL
```

---

### 2.2 Corrigir spoofing de IP

**Arquivo:** `includes/security.php` (função `security_client_ip()`)

**Problema atual:** confia cegamente em `HTTP_X_FORWARDED_FOR` e `HTTP_CLIENT_IP`.

**Solução:** usar `REMOTE_ADDR` por padrão; só usar headers quando houver proxy confiável configurado.

**Código sugerido:**
```php
function security_client_ip(): string
{
    // Lista de IPs de proxies confiáveis (configurar no .env/vhost)
    $trustedProxies = defined('TRUSTED_PROXIES')
        ? array_map('trim', explode(',', TRUSTED_PROXIES))
        : [];

    $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';

    if ($trustedProxies === [] || !in_array($remoteAddr, $trustedProxies, true)) {
        return filter_var($remoteAddr, FILTER_VALIDATE_IP) ? $remoteAddr : '';
    }

    $header = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['HTTP_CLIENT_IP'] ?? $remoteAddr;
    $ips = array_map('trim', explode(',', $header));

    foreach ($ips as $ip) {
        $ip = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        if ($ip !== false) {
            return $ip;
        }
    }

    return filter_var($remoteAddr, FILTER_VALIDATE_IP) ? $remoteAddr : '';
}
```

**Configuração no vhost:**
```apache
SetEnv TRUSTED_PROXIES "127.0.0.1,10.0.0.0/8"
```

---

### 2.3 Corrigir SQL Injection

**Arquivos:**
- `includes/api/chamados/v2_list.php` — count com `$userId` concatenado.
- `includes/api/admin/email_imports_list.php`
- `includes/api/notificacoes/listar.php`
- `includes/api/formularios/admin_dynamic_form_migrations.php`
- `includes/api/chamados/v2_templates.php`

**Padrão de correção:**
```php
// Antes (inseguro)
$stmt = $conn->prepare("SELECT COUNT(*) FROM chamados c WHERE c.usuario_id = " . $userId);
$stmt->execute();

// Depois
$stmt = $conn->prepare("SELECT COUNT(*) FROM chamados c WHERE c.usuario_id = :user_id");
$stmt->execute([':user_id' => $userId]);
```

**Regra de ouro:** nenhuma variável concatenada em SQL; prepared statements em 100% das queries.

---

### 2.4 Corrigir XSS

**Arquivos:**
- `chamados.php` — sanitizar mensagens do chat ao exibir.
- `includes/js/chamados.js` — substituir `innerHTML` por `textContent` ou usar `escapeHtml`.
- `kb_article.php` — usar `app_purify_html()` em vez de `kb_sanitize_content()`.

**Exemplo JS:**
```javascript
// Antes
element.innerHTML = email;

// Depois
element.textContent = email;
```

**Exemplo PHP:**
```php
// Antes
echo $mensagem;

// Depois
// se for texto puro
echo e($mensagem);
// se for HTML rico permitido
echo app_purify_html($mensagem);
```

---

### 2.5 Adicionar CSRF

**Arquivos:**
- `gerar_senha.php`
- `relatorios.php` (exportação CSV)
- `includes/api/admin/database_dump_compare.php` (ação download)

**Exemplo em `gerar_senha.php`:**
```php
$csrfToken = security_csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!security_validate_csrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        $erro = 'Token CSRF inválido. Atualize a página.';
    } else {
        // ...
    }
}
```

No formulário:
```html
<input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
```

---

### 2.6 Substituir `md5()` por `password_hash/verify`

**Arquivo:** `senha_chamado.php`

**Código atual:**
```php
$senhaMd5 = md5($novaSenha);
```

**Correção:** remover a coluna `senha_md5` e usar apenas `ticket_password_reset_encrypt()` (ou `password_hash`).

```php
$senhaCriptografada = ticket_password_reset_encrypt($novaSenha);
// não gerar md5
```

**Cuidado:** se o n8n ou outro sistema consome o `senha_md5`, atualizar a integração antes de remover.

---

### 2.7 Remover debug console de produção

**Arquivos:**
- `redefinir_senha.php`
- `notify.php`
- `profile.php`

**Solução:** tornar a inclusão condicional ao ambiente.

```php
if (defined('APP_ENV') && APP_ENV === 'local') {
    require_once __DIR__ . '/includes/debug_console.php';
}
```

---

### 2.8 Reforçar validação de uploads

**Arquivos:**
- `openticket.php`
- `chamados.php`
- `includes/api/usuarios/upload_profile_photo.php`
- `includes/api/kb/upload_anexo.php`
- `includes/api/notificacoes/admin_announcements_create.php`

**Checklist por upload:**
- [ ] Validar `$_FILES['name']` por whitelist de extensão.
- [ ] Validar MIME real com `finfo_file()`.
- [ ] Limitar tamanho.
- [ ] Renomear para hash aleatório.
- [ ] Nunca usar nome original no path final.
- [ ] Garantir que o arquivo fique fora do DocumentRoot quando possível.

**Exemplo:**
```php
$allowedExtensions = ['jpg', 'jpeg', 'png', 'pdf'];
$ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

if (!in_array($ext, $allowedExtensions, true)) {
    throw new Exception('Extensão não permitida.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file['tmp_name']);
$allowedMimes = ['image/jpeg', 'image/png', 'application/pdf'];

if (!in_array($mime, $allowedMimes, true)) {
    throw new Exception('Tipo de arquivo não permitido.');
}

$newName = bin2hex(random_bytes(16)) . '.' . $ext;
```

---

### 2.9 Corrigir exposição de dados sensíveis

**Arquivo:** `notify.php`

**Código atual:**
```php
die("Erro ao carregar notificações: " . $e->getMessage());
```

**Correção:**
```php
error_log('[NOTIFY] Erro: ' . $e->getMessage());
die('Erro ao carregar notificações. Tente novamente mais tarde.');
```

---

## 3. Checklist de validação

- [ ] `ALTER`/`CREATE` removidos do runtime.
- [ ] `security_client_ip()` valida proxies confiáveis.
- [ ] Nenhuma concatenação de variável em SQL restante.
- [ ] Todas as saídas dinâmicas usam `e()` ou `app_purify_html()`.
- [ ] `innerHTML` no JS só recebe HTML confiável; dados dinâmicos usam `textContent`/`escapeHtml`.
- [ ] Formulários de ação possuem token CSRF.
- [ ] `md5` removido de fluxos de senha.
- [ ] `debug_console.php` só carrega em ambiente local.
- [ ] Uploads validam extensão, MIME e renomeiam arquivo.
- [ ] Logs de erro não expõem detalhes internos.

---

## 4. Testes recomendados

1. **Testes de segurança manual:**
   - Tentar injetar `<script>alert(1)</script>` em campos de texto.
   - Tentar enviar `HTTP_X_FORWARDED_FOR: 1.2.3.4` sem proxy confiável.
   - Tentar acessar `database_dump_compare.php?action=download` sem CSRF.
   - Tentar fazer upload de `.php` disfarçado.

2. **Testes funcionais:**
   - Abrir, editar, fechar e exportar chamados.
   - Redefinir senha.
   - Enviar anexo no KB e no chamado.
   - Verificar notificações.

3. **Testes de instalação:**
   - Instalar o projeto do zero e confirmar que tabelas são criadas apenas pelas migrations.
