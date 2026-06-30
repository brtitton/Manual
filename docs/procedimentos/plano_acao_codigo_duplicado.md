# Plano de Ação — Centralização de Código Duplicado

> **Objetivo:** reduzir a duplicação de código, facilitar manutenção e evitar inconsistências.  
> **Prazo estimado:** 2–3 semanas.  
> **Não altere código sem revisar este plano.**

---

## 1. Resumo das duplicações

Foram identificados **30 padrões** de duplicação. Este plano foca nos **15 mais impactantes**.

| # | Padrão | Ocorrências | Centralizar em |
|---|--------|-------------|----------------|
| 1 | Conexão com banco | Centenas | `Database::getConnection()` cacheada ou `app_db_connection()` |
| 2 | Envio de e-mail | 3 arquivos | `SystemMailer::send()` |
| 3 | Dados do usuário logado | 10+ páginas | `Permissions::currentUser()` |
| 4 | Geração/validação de CSRF | várias | `security_csrf_token()` / `security_require_csrf_json()` |
| 5 | Histórico de chamado | 4 arquivos | `TicketHistory::addSystemMessage()` |
| 6 | Notificações | 3 APIs | `NotificationRepository` |
| 7 | Schema em runtime | 7 classes | `SchemaManager` |
| 8 | Visibilidade de tipos | 2 arquivos | `Permissions::ticketTypeVisibleForUser()` |
| 9 | Upload/anexo | 2+ arquivos | `TicketAttachment` |
| 10 | Sanitização KB | 2 funções | `app_purify_html()` |
| 11 | Comparadores DB | 2 classes | `AbstractDatabaseComparator` |
| 12 | Exportadores ZIP | 2 classes | `ZipArchiveExporter` |
| 13 | Abertura de chamado | 4 lugares | `TicketService::create()` |
| 14 | Permissões de chamado | várias | `Permissions::currentTicketContext()` |
| 15 | Escape HTML no JS | 10+ arquivos | `window.AdminShared.escapeHtml` |

---

## 2. Tarefas detalhadas

### 2.1 Conexão com banco

**Padrão repetido:**
```php
$db = new Database();
$conn = $db->getConnection();
```

**Solução:** cachear a conexão na classe `Database`.

```php
// includes/config/database.php
class Database
{
    private static ?PDO $connection = null;

    public function getConnection(): PDO
    {
        if (self::$connection === null) {
            // ... lógica atual de conexão ...
            self::$connection = $pdo;
        }
        return self::$connection;
    }
}
```

**Benefício:** reduz de ~300 instanciações para 1 por request.

**Arquivos a refatorar:** todos que instanciam `new Database()`.

---

### 2.2 Envio de e-mail

**Arquivos:**
- `includes/api/email/enviar_email_simples.php`
- `includes/api/email/enviar_email.php`
- `includes/classes/SystemMailer.php`

**Solução:** migrar todos para `SystemMailer::send()`.

```php
$mailer = new SystemMailer();
$result = $mailer->send($to, $subject, $body, $options);
```

**Passos:**
1. Verificar se `SystemMailer` cobre todos os casos de uso.
2. Marcar `enviar_email_simples.php` e `enviar_email.php` como deprecados.
3. Substituir chamadas e testar envios.

---

### 2.3 Dados do usuário logado

**Query repetida:**
```php
SELECT nome, email, usuario, nivel, cargo, foto, grupo FROM usuarios WHERE id = :id LIMIT 1
```

**Solução:** criar `Permissions::currentUser()` com cache.

```php
// includes/classes/Permissions.php
public static function currentUser(?PDO $conn = null): ?array
{
    static $user = null;
    if ($user !== null) {
        return $user;
    }

    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return null;
    }

    $conn = $conn ?? app_db_connection();
    $stmt = $conn->prepare("SELECT id, nome, email, usuario, nivel, cargo, foto, grupo FROM usuarios WHERE id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    return $user;
}
```

**Arquivos a refatorar:** `chamados.php`, `chamados_v2/*.php`, `kb.php`, `profile.php`, etc.

---

### 2.4 CSRF

**Padrão repetido:**
```php
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];
```

**Solução:** usar `security_csrf_token()` em todas as páginas.

**Em APIs:**
```php
security_require_csrf_json($token);
```

**Arquivos a refatorar:** `admin.php`, `chamados.php`, `chamados_v2/*.php`, `openticket.php`, `profile.php`, etc.

---

### 2.5 Histórico de chamado

**Query repetida:**
```php
INSERT INTO atualizacoes_chamado (chamado_id, autor, mensagem, anexo, data)
VALUES (?, 'Sistema', ?, NULL, NOW())
```

**Solução:** usar `TicketHistory::addSystemMessage()`.

```php
TicketHistory::addSystemMessage($conn, $chamadoId, 'Chamado assumido pelo técnico.');
```

**Arquivos:** `atualizar_status.php`, `atualizar_urgencia.php`, `assumir-chamado.php`, `openticket.php`.

---

### 2.6 Notificações

**Função duplicada:** `salvarOuAtualizarNotificacao`

**Arquivos:**
- `includes/api/chamados/atualizar_status.php`
- `includes/api/chamados/atualizar_urgencia.php`
- `includes/api/chamados/assumir-chamado.php`

**Solução:** criar `NotificationRepository`.

```php
class NotificationRepository
{
    public function __construct(private PDO $conn) {}

    public function saveOrUpdate(int $userId, string $type, string $title, string $message, ?int $entityId = null): void
    {
        // lógica unificada
    }
}
```

---

### 2.7 Schema em runtime

**Padrão:** várias classes fazem `CREATE TABLE IF NOT EXISTS` / `ALTER TABLE`.

**Solução:**
1. Aplicar migration consolidada `database/migrations/20260616_consolida_schema_runtime.sql`.
2. Criar `SchemaManager` para verificações leitura.
3. Remover `ensureSchema()` das classes.

```php
class SchemaManager
{
    public function __construct(private PDO $conn) {}

    public function tableExists(string $table): bool
    {
        $stmt = $this->conn->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);
        return (bool)$stmt->fetch();
    }

    public function columnExists(string $table, string $column): bool
    {
        $stmt = $this->conn->prepare("SHOW COLUMNS FROM {$table} LIKE ?");
        $stmt->execute([$column]);
        return (bool)$stmt->fetch();
    }
}
```

---

### 2.8 Visibilidade de tipos de chamado

**Arquivos:**
- `openticket.php` — `ticket_type_visible_for_user()`
- `includes/api/formularios/dynamic_form_public.php` — `dynamic_public_ticket_type_allowed()`

**Solução:** mover para `Permissions::ticketTypeVisibleForUser()`.

---

### 2.9 Upload/anexo de chamado

**Arquivos:** `chamados.php`, `openticket.php`.

**Solução:** criar `TicketAttachment`.

```php
class TicketAttachment
{
    public function __construct(private PDO $conn) {}

    public function upload(array $file, int $ticketId, int $userId): array
    {
        // validação, renomeação, persistência
    }

    public function isImage(string $ext): bool;
    public function isPdf(string $ext): bool;
    public function url(string $filename): string;
}
```

---

### 2.10 Sanitização KB

**Solução simples:** substituir `kb_sanitize_content()` por `app_purify_html()`.

---

### 2.11 Comparadores de banco

**Arquivos:** `DatabaseComparator.php`, `DatabaseComparatorPro.php`.

**Solução:** extrair `AbstractDatabaseComparator`.

---

### 2.12 Exportadores ZIP

**Arquivos:** `ProjectArchiveExporter.php`, `DataArchiveExporter.php`.

**Solução:** criar `ZipArchiveExporter` base.

---

### 2.13 Abertura de chamado

**Arquivos:**
- `openticket.php`
- `includes/api/chamados/admin_create_ticket.php`
- `includes/api/n8n/n8n_email_tickets.php`
- `includes/api/formularios/dynamic_form_public.php`

**Solução:** criar `TicketService::create()`.

```php
class TicketService
{
    public function __construct(private PDO $conn) {}

    public function create(array $data, int $createdBy): int
    {
        // validação, insert, histórico, notificação, e-mail
    }
}
```

---

### 2.14 Permissões de chamado

**Padrão repetido:**
```php
$canViewAll = Permissions::canManageTicketsFor($userNivel, $userCargo);
$isAdmin = Permissions::isAdminLevel($userNivel);
$isTech = Permissions::isTechnicianLevel($userNivel);
```

**Solução:**
```php
$context = Permissions::currentTicketContext();
// ['canViewAll' => ..., 'isAdmin' => ..., 'isTech' => ...]
```

---

### 2.15 Escape HTML no JS

**Solução:** exportar `escapeHtml` de `admin.js` no `window.AdminShared`.

```javascript
// includes/js/admin.js
window.AdminShared = {
    escapeHtml,
    fetchJson,
    // ...
};
```

Nos outros scripts, usar `window.AdminShared.escapeHtml(text)`.

---

## 3. Checklist de validação

- [ ] `new Database()` reduzido a 1 conexão por request.
- [ ] Todos os envios de e-mail usam `SystemMailer`.
- [ ] Dados do usuário logado vêm de `Permissions::currentUser()`.
- [ ] CSRF usa funções de `includes/security.php`.
- [ ] Histórico de chamado usa `TicketHistory::addSystemMessage()`.
- [ ] Notificações usam `NotificationRepository`.
- [ ] `ensureSchema` removido das classes.
- [ ] `Permissions::ticketTypeVisibleForUser()` centraliza visibilidade.
- [ ] Uploads usam `TicketAttachment`.
- [ ] `app_purify_html()` usado na KB.
- [ ] `escapeHtml` reutilizado via `window.AdminShared`.

---

## 4. Testes recomendados

1. Regressão em todas as telas refatoradas.
2. Teste de envio de e-mail (SMTP).
3. Teste de upload de anexo/foto.
4. Teste de abertura de chamado por usuário, admin, e-mail e formulário dinâmico.
5. Teste de notificações ao atualizar status/urgência.
