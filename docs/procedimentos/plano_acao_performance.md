# Plano de Ação — Performance MySQL

> **Objetivo:** eliminar gargalos de banco de dados e melhorar o tempo de resposta das telas mais usadas.  
> **Prazo estimado:** 1–2 semanas.  
> **Não altere código sem revisar este plano.**

---

## 1. Resumo dos gargalos

| # | Problema | Impacto |
|---|----------|---------|
| 1 | Listagem de chamados sem paginação | Carrega todo histórico na memória |
| 2 | N+1 em formulários dinâmicos | Uma query por chamado |
| 3 | `LIKE '%texto%'` bilateral | Full scan em campos texto |
| 4 | Funções em colunas indexadas (`UPPER`, `DATE`, `LOWER`) | Impede uso de índices |
| 5 | `SELECT *` em tabelas grandes | Trafega dados desnecessários |
| 6 | Índices ausentes | Queries lentas em listagens e filtros |
| 7 | Tipos inconsistentes (`unsigned`, `latin1`) | Joins ineficientes |
| 8 | Ausência de `EXPLAIN` automatizado | Regressões passam despercebidas |

---

## 2. Tarefas detalhadas

### 2.1 Paginar listagem de chamados

**Arquivo:** `chamados.php` (linha ~680)

**Query atual (problema):**
```php
$stmt = $conn->prepare("SELECT c.*, us.nome AS nome_solicitante, ua.nome AS nome_atendente
                        FROM chamados c
                        LEFT JOIN usuarios us ON c.usuario_id = us.id
                        LEFT JOIN usuarios ua ON c.atendente_id = ua.id
                        WHERE ...
                        ORDER BY c.data_criacao DESC");
$stmt->execute();
$chamados = $stmt->fetchAll(PDO::FETCH_ASSOC);
```

**Correção:**
```php
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$offset = ($page - 1) * $perPage;

$stmt = $conn->prepare("SELECT c.id, c.assunto, c.status, c.data_criacao,
                               us.nome AS nome_solicitante,
                               ua.nome AS nome_atendente
                        FROM chamados c
                        LEFT JOIN usuarios us ON c.usuario_id = us.id
                        LEFT JOIN usuarios ua ON c.atendente_id = ua.id
                        WHERE ...
                        ORDER BY c.data_criacao DESC
                        LIMIT :limit OFFSET :offset");
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
```

**Front:** adicionar paginação na tabela (Bootstrap pagination).

---

### 2.2 Eliminar N+1 em formulários dinâmicos

**Arquivo:** `chamados.php` (linhas ~749-814)

**Problema:** loop por chamado executando query para buscar formulário dinâmico.

**Correção:** carregar todos os formulários de uma vez.

```php
$ticketTypeIds = array_column($chamados, 'ticket_type_id');
$placeholders = implode(',', array_fill(0, count($ticketTypeIds), '?'));

$stmt = $conn->prepare("SELECT * FROM dynamic_forms
                        WHERE ticket_type_id IN ($placeholders)
                          AND is_active = 1");
$stmt->execute($ticketTypeIds);
$formularios = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Mapear por ticket_type_id
$mapaFormularios = [];
foreach ($formularios as $f) {
    $mapaFormularios[$f['ticket_type_id']] = $f;
}

// No loop, usar $mapaFormularios[$chamado['ticket_type_id']]
```

---

### 2.3 Substituir `LIKE '%x%'` por `FULLTEXT`

**Arquivos:**
- `includes/bi/BIEngine.php`
- `includes/api/usuarios/listar_usuarios.php`
- `includes/api/admin/admin_audit_logs.php`
- `includes/api/kb/sugestoes_chamado.php`

**Índice FULLTEXT já existente:**
```sql
FULLTEXT INDEX ft_chamados_search (assunto, descricao)
```

**Exemplo de correção:**
```php
// Antes
WHERE c.assunto LIKE :busca OR c.descricao LIKE :busca

// Depois
WHERE MATCH(c.assunto, c.descricao) AGAINST (:busca IN BOOLEAN MODE)
```

**Fallback:** se a busca for muito curta (< 4 caracteres), manter `LIKE` com prefixo (`LIKE 'texto%'`).

---

### 2.4 Remover funções em colunas indexadas

**Problema comum:** `UPPER(status)`, `DATE(data_criacao)`, `LOWER(email)`.

**Solução:** normalizar os dados no insert/update e comparar diretamente.

```php
// Antes
WHERE UPPER(status) = 'ABERTO'

// Depois
WHERE status = 'ABERTO'
```

```php
// Antes
WHERE DATE(data_criacao) = CURDATE()

// Depois
WHERE data_criacao >= CURDATE()
  AND data_criacao < CURDATE() + INTERVAL 1 DAY
```

```php
// Antes
WHERE LOWER(email) = LOWER(:email)

// Depois
WHERE email = LOWER(:email)  // garantir que o insert salva em minúsculas
```

**Arquivos a revisar:**
- `home.php`
- `analytic.php`
- `relatorios.php`
- `includes/api/chamados/v2_list.php`
- `includes/api/chamados/v2_kpis.php`
- `includes/api/admin/admin_audit_logs.php`
- `includes/classes/ScheduledTasks.php`
- `includes/bi/BIEngine.php`

---

### 2.5 Selecionar apenas colunas necessárias

**Regra:** nunca usar `SELECT *` em listagens ou consultas frequentes.

**Arquivos a revisar:**
- `chamados.php:689-706`
- `chamados.php:842` (`atualizacoes_chamado`)
- `includes/api/admin/email_imports_list.php:44`
- `includes/api/chamados/atualizar_status.php:210`
- `includes/api/formularios/admin_dynamic_forms.php:429`

**Exemplo:**
```php
// Antes
SELECT * FROM usuarios WHERE id = ?

// Depois
SELECT id, nome, email, nivel, cargo, foto FROM usuarios WHERE id = ?
```

---

### 2.6 Criar e remover índices

#### Índices a criar

```sql
-- Listagens de chamados
ALTER TABLE chamados ADD KEY idx_chamados_status_data (status, data_criacao);
ALTER TABLE chamados ADD KEY idx_chamados_user_status_data (usuario_id, status, data_criacao);
ALTER TABLE chamados ADD KEY idx_chamados_tech_status_data (atendente_id, status, data_criacao);
ALTER TABLE chamados ADD KEY idx_chamados_data_criacao (data_criacao);
ALTER TABLE chamados ADD KEY idx_chamados_completed_at (completed_at);

-- Notificações
ALTER TABLE notifications ADD KEY idx_notifications_user_read (user_id, deleted_at, is_read, created_at);

-- Auditoria
ALTER TABLE audit_logs ADD KEY idx_audit_created_action (created_at, action);
ALTER TABLE audit_logs ADD KEY idx_audit_user_created (user_id, created_at);

-- Performance
ALTER TABLE performance_log ADD KEY idx_perf_created_route (created_at, route);
ALTER TABLE performance_log ADD KEY idx_perf_user_created (user_id, created_at);

-- Usuários
ALTER TABLE usuarios ADD KEY idx_usuarios_ativo_nome (ativo, nome);
ALTER TABLE usuarios ADD KEY idx_usuarios_setor (setor);

-- Base de conhecimento
ALTER TABLE kb_articles ADD KEY idx_kb_art_published (published_at);
ALTER TABLE kb_articles ADD KEY idx_kb_art_vis_status (visibility, status);
ALTER TABLE kb_categories ADD KEY idx_kb_cat_slug (slug);

-- Formulários dinâmicos
ALTER TABLE dynamic_forms ADD KEY idx_dyn_forms_type_motive_active (ticket_type_id, ticket_motive_id, is_active);

-- Avisos
ALTER TABLE admin_announcement_reads ADD UNIQUE KEY uq_announcement_user (announcement_id, user_id);
```

#### Índices redundantes a remover

```sql
ALTER TABLE usuarios DROP INDEX idx_email;      -- UNIQUE KEY email já existe
ALTER TABLE usuarios DROP INDEX idx_usuario;    -- UNIQUE KEY usuario já existe
ALTER TABLE tokens_recuperacao DROP INDEX idx_token; -- UNIQUE KEY token já existe
```

---

### 2.7 Normalizar tipos e charset

#### Alinhar tipos de chaves estrangeiras

```sql
-- notifications.user_id é unsigned enquanto usuarios.id não é
ALTER TABLE notifications MODIFY user_id INT NOT NULL;

-- ticket_logs.ticket_id unsigned vs chamados.id int(10) unsigned
ALTER TABLE ticket_logs MODIFY ticket_id INT UNSIGNED NOT NULL;
```

#### Converter tabelas `latin1` para `utf8mb4`

```sql
ALTER TABLE atualizacoes_chamado CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE ticket_logs CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE admin_announcements CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE admin_announcement_reads CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

---

### 2.8 Adicionar `EXPLAIN` ao profiler

**Arquivo:** `includes/classes/PerformanceProfiler.php`

**Sugestão:** quando uma query ultrapassar o threshold (ex.: 200ms), salvar o `EXPLAIN`.

```php
if ($durationMs > 200) {
    $explainStmt = $conn->query("EXPLAIN FORMAT=JSON " . $sql);
    $explain = $explainStmt->fetch(PDO::FETCH_ASSOC);
    // salvar em performance_log junto com a query
}
```

No painel `admin/performance_metrics.php`, adicionar aba "Queries sem índice".

---

## 3. Checklist de validação

- [ ] Listagem de chamados paginada (25 itens/página).
- [ ] N+1 de formulários dinâmicos eliminado.
- [ ] `LIKE '%x%'` substituído por `FULLTEXT` ou `LIKE 'prefixo%'`.
- [ ] Nenhum `UPPER()/LOWER()/DATE()` em colunas usadas no `WHERE`.
- [ ] Nenhum `SELECT *` em queries de listagem/busca.
- [ ] Índices criados e redundantes removidos.
- [ ] Tipos de FK alinhados.
- [ ] Tabelas convertidas para `utf8mb4`.
- [ ] Profiler capturando `EXPLAIN` de queries lentas.

---

## 4. Testes recomendados

1. **Antes e depois:** medir tempo de carga da página inicial e da listagem de chamados.
2. **MySQL `EXPLAIN`:** verificar se as queries principais usam índices.
3. **Carga:** simular 50 usuários simultâneos na listagem de chamados.
4. **Busca:** testar busca textual com termos de 3, 5 e 10 caracteres.
5. **Exportação:** garantir que exportação de audit logs não estoure memória.
