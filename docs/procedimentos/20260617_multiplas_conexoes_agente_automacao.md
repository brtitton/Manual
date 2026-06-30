# Multiplas conexoes de agente na automacao

## 1. Contexto e problema

O painel **Administracao → Automacao** possuia uma unica configuracao de agente no arquivo `includes/config/automation_config.json`, com uma unica chave (`settings.api_key`). Qualquer agente Python/Linux autenticado com essa chave podia puxar qualquer job da fila `automation_jobs`.

Com o crescimento da automacao, surgiu a necessidade de ter **varios agentes** trabalhando simultaneamente, cada um com:
- Chave de acesso propria;
- Tipo distinto (Python, n8n, custom/outro);
- Aplicacao diferente (terminais Python distintos, workflows n8n, ferramentas externas);
- Auditoria individual (ultimo heartbeat, hostname, versao).

## 2. Proposta

Criar um modulo de **Conexoes de agente**, no mesmo estilo do **Construtor de automacao** ja existente. O administrador deve conseguir cadastrar, editar, ativar/desativar, excluir e regenerar a chave de cada agente pelo painel.

A abordagem escolhida foi a **minima viavel**: manter a fila atual funcionando, adicionar uma tabela de agentes e autenticar a ponte `linux_bridge.php` pela chave cadastrada no banco, com fallback para a chave global legada.

## 3. Decisoes arquiteturais

- **Banco de dados**: nova tabela `automation_agents` para persistir conexoes.
- **Hash de chave**: a chave em texto claro nao e armazenada; guardamos `SHA-256` da chave e uma mascara (`api_key_mask`) apenas para exibicao.
- **Fallback**: a chave global do JSON continua funcionando ate que todos os agentes sejam migrados.
- **Fila compartilhada**: nesta primeira versao, jobs sem `agent_id` podem ser puxados por qualquer agente autenticado. Isso preserva o comportamento atual.
- **Capacidades**: campo opcional `capabilities_json` para catalogar habilidades do agente (ex.: `ad`, `email`, `camg_unlock`), preparando terreno para futura filtragem por capability.

## 4. Schema

Migration: `database/migrations/20260617_create_automation_agents.sql`

> A migration e compativel com **MySQL 5.7+ e MySQL 8.0+**. As colunas e indices auxiliares so sao adicionados se ainda nao existirem.

```sql
CREATE TABLE IF NOT EXISTS automation_agents (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    agent_type ENUM('python','n8n','custom') NOT NULL DEFAULT 'python',
    base_url VARCHAR(500) NULL,
    api_key_hash VARCHAR(255) NOT NULL,
    api_key_mask VARCHAR(80) NULL,
    capabilities_json JSON NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_seen_at DATETIME NULL,
    hostname VARCHAR(190) NULL,
    version VARCHAR(60) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_automation_agents_name (name),
    KEY idx_automation_agents_type (agent_type),
    KEY idx_automation_agents_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Adiciona coluna agent_id em automation_jobs se nao existir
SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.columns
     WHERE table_schema = DATABASE()
       AND table_name = 'automation_jobs'
       AND column_name = 'agent_id'
);
SET @add_col = IF(@col_exists = 0, 'ALTER TABLE automation_jobs ADD COLUMN agent_id INT UNSIGNED NULL AFTER id', 'SELECT 1');
PREPARE add_agent_id FROM @add_col;
EXECUTE add_agent_id;
DEALLOCATE PREPARE add_agent_id;

SET @idx_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
     WHERE table_schema = DATABASE()
       AND table_name = 'automation_jobs'
       AND index_name = 'idx_automation_jobs_agent_id'
);
SET @add_idx = IF(@idx_exists = 0, 'ALTER TABLE automation_jobs ADD KEY idx_automation_jobs_agent_id (agent_id)', 'SELECT 1');
PREPARE add_agent_idx FROM @add_idx;
EXECUTE add_agent_idx;
DEALLOCATE PREPARE add_agent_idx;

-- Adiciona coluna agent_record_id em automation_agent_heartbeats se nao existir
SET @col_exists2 = (
    SELECT COUNT(*) FROM information_schema.columns
     WHERE table_schema = DATABASE()
       AND table_name = 'automation_agent_heartbeats'
       AND column_name = 'agent_record_id'
);
SET @add_col2 = IF(@col_exists2 = 0, 'ALTER TABLE automation_agent_heartbeats ADD COLUMN agent_record_id INT UNSIGNED NULL AFTER agent_id', 'SELECT 1');
PREPARE add_record_id FROM @add_col2;
EXECUTE add_record_id;
DEALLOCATE PREPARE add_record_id;

SET @idx_exists2 = (
    SELECT COUNT(*) FROM information_schema.statistics
     WHERE table_schema = DATABASE()
       AND table_name = 'automation_agent_heartbeats'
       AND index_name = 'idx_automation_agent_heartbeats_record_id'
);
SET @add_idx2 = IF(@idx_exists2 = 0, 'ALTER TABLE automation_agent_heartbeats ADD KEY idx_automation_agent_heartbeats_record_id (agent_record_id)', 'SELECT 1');
PREPARE add_record_idx FROM @add_idx2;
EXECUTE add_record_idx;
DEALLOCATE PREPARE add_record_idx;
```

## 5. Backend

### 5.1 Classe `includes/classes/AutomationAgent.php`

Metodos principais:

| Metodo | Descricao |
|---|---|
| `list(PDO $conn): array` | Lista todas as conexoes. |
| `getById(PDO $conn, int $id): ?array` | Busca conexao por ID. |
| `getByKeyHash(PDO $conn, string $hash): ?array` | Autentica agente pelo hash da chave. |
| `save(PDO $conn, array $data, ?int $userId): array` | Cria ou atualiza conexao; gera chave quando necessario. |
| `toggle(PDO $conn, int $id, bool $active): bool` | Ativa/desativa conexao. |
| `delete(PDO $conn, int $id): bool` | Remove conexao. |
| `touch(PDO $conn, int $id, array $heartbeat): bool` | Atualiza `last_seen_at`, hostname, versao e capabilities. |
| `generateKey(): string` | Gera chave no formato `glpi_agent_<hex>`. |
| `hashKey(string $key): string` | Retorna `hash('sha256', $key)`. |
| `maskKey(string $key): string` | Exibe `abcd********************xyz`. |

### 5.2 API admin `includes/api/admin/admin_automation.php`

Novas acoes JSON:

| Acao | Descricao |
|---|---|
| `list_agents` | Retorna lista de conexoes. |
| `save_agent` | Cria ou atualiza conexao. Devolve `api_key` quando uma nova chave e gerada. |
| `toggle_agent` | Ativa/desativa conexao. |
| `delete_agent` | Remove conexao. |
| `rotate_agent_key` | Gera nova chave para uma conexao existente. |

### 5.3 Ponte `includes/api/automation/linux_bridge.php`

Fluxo de autenticacao:

1. Le `X-Automation-Key` ou `Authorization: Bearer <token>`.
2. Calcula `SHA-256` da chave fornecida.
3. Busca em `automation_agents` por `api_key_hash = ? AND is_active = 1`.
4. Se encontrar: autentica como esse agente e define `agent_record_id`.
5. Se nao encontrar: valida contra a chave global legada do JSON (`settings.api_key`).
6. Rejeita com HTTP 401 se ambas falharem.

Nas acoes `heartbeat` e `poll`, a ponte registra o heartbeat tanto na tabela `automation_agent_heartbeats` quanto na propria `automation_agents` (via `AutomationAgent::touch`).

### 5.4 Fila `includes/classes/AutomationQueue.php`

- `enqueue()` agora aceita `agent_id` opcional no job.
- `pull()` aceita `?int $agentRecordId`. Se informado, puxa apenas jobs onde `agent_id IS NULL OR agent_id = :agent_record_id`.
- `heartbeat()` aceita `agent_record_id`.

## 6. Frontend

### 6.1 Painel `includes/partials/admin_automation_panel.php`

A secao **"Conexao do agente"** foi dividida em duas:

1. **Conexoes de agente**
   - Lista de conexoes cadastradas.
   - Formulario com nome, tipo, URL base, capacidades, status e campo de chave gerada.
   - Botoes: ativar/desativar, editar, nova chave, excluir.

2. **Configuracoes globais da fila**
   - URL da ponte (readonly).
   - Status da fila, expiracao do token, categoria padrao, destino AD padrao, tecnico automacao.
   - **Chave global legada**: fallback ate migrar todos os agentes.

### 6.2 JavaScript `includes/js/admin_automation.js`

Funcoes adicionadas:

| Funcao | Descricao |
|---|---|
| `renderAgents()` | Renderiza a lista de conexoes. |
| `saveAgent()` | Envia formulario de criacao/edicao. |
| `editAgent()` | Preenche formulario para edicao. |
| `resetAgentForm()` | Limpa o formulario. |
| `handleAgentsClick()` | Trata acoes de toggle, editar, nova chave e excluir. |

A chave gerada e exibida uma unica vez no campo "Chave gerada" apos salvar ou rotacionar.

## 7. Seguranca

- Chaves em texto claro **nunca** sao persistidas; apenas o hash SHA-256 e guardado.
- A chave so e exibida no frontend no momento da criacao ou rotacao.
- Comparacao de chaves usa `hash_equals()` para evitar timing attacks.
- Conexoes inativas (`is_active = 0`) sao rejeitadas na ponte.
- Fallback da chave global deve ser removido assim que todos os agentes forem migrados.
- CSRF continua sendo validado em todas as acoes admin.

## 8. Rollout e migracao

### 8.1 Ambiente local (ja aplicado)

As migrations foram aplicadas no banco `cohab_chamados` do Laragon:

```bash
/c/laragon/bin/mysql/mysql-5.7.39-winx64/bin/mysql -h localhost -u root cohab_chamados < database/migrations/20260617_create_automation_agents.sql
/c/laragon/bin/mysql/mysql-5.7.39-winx64/bin/mysql -h localhost -u root cohab_chamados < database/migrations/20260617_alter_automation_agents_mask_size.sql
```

Verificacao:
```sql
SHOW COLUMNS FROM automation_agents;
SHOW COLUMNS FROM automation_jobs LIKE 'agent_id';
SHOW COLUMNS FROM automation_agent_heartbeats LIKE 'agent_record_id';
```

### 8.2 Producao

1. **Backup obrigatorio** do banco de producao antes de aplicar qualquer migration.

2. Aplicar as migrations:
   ```bash
   mysql -h <HOST_PROD> -u <USUARIO_PROD> -p <NOME_BANCO_PROD> < database/migrations/20260617_create_automation_agents.sql
   mysql -h <HOST_PROD> -u <USUARIO_PROD> -p <NOME_BANCO_PROD> < database/migrations/20260617_alter_automation_agents_mask_size.sql
   ```

3. Verificar se as colunas foram criadas:
   ```sql
   SHOW COLUMNS FROM automation_agents;
   SHOW COLUMNS FROM automation_jobs LIKE 'agent_id';
   SHOW COLUMNS FROM automation_agent_heartbeats LIKE 'agent_record_id';
   ```

4. Acessar **Administracao → Automacao** e cadastrar cada agente existente.

5. Copiar a chave gerada para o `.env` de cada agente:
   ```bash
   GLPI_BRIDGE_URL=https://ti.cohab.mg.gov.br/glpi/includes/api/automation/linux_bridge.php
   GLPI_AGENT_KEY=glpi_agent_...
   ```

6. Testar `poll`, `heartbeat` e `complete` com a nova chave.

7. Apos confirmar que todos os agentes funcionam com chaves individuais:
   - Limpar o campo "Chave global legada";
   - Salvar configuracoes globais.

### 8.3 Rollback (se necessario)

Se for preciso desfazer a migration em producao, execute:

```sql
ALTER TABLE automation_jobs DROP COLUMN agent_id;
ALTER TABLE automation_agent_heartbeats DROP COLUMN agent_record_id;
DROP TABLE automation_agents;
```

> A chave global legada continuara funcionando se ainda estiver preenchida no JSON.

## 9. Testes realizados

### 9.1 Lint e validacao estatica

- `php -l` em todos os arquivos PHP alterados/novos (PHP 8.3.30).
- `node --check includes/js/admin_automation.js`.

### 9.2 Banco de dados

- Migration aplicada com sucesso no banco local `cohab_chamados` (MySQL 5.7.39 do Laragon).
- Verificacao do schema apos migration:
  - `automation_agents` criada com todos os campos.
  - `automation_jobs.agent_id` criada.
  - `automation_agent_heartbeats.agent_record_id` criada.

### 9.3 Teste funcional multi-agente

Script: `database/migrations/tests/test_multi_agent.php`

Por padrao o teste remove os dados de teste ao final. Para preservar os agentes criados, use:

```bash
php database/migrations/tests/test_multi_agent.php --keep-data
```

O teste:
1. Cria 3 agentes (python, n8n, custom).
2. Autentica cada um na ponte `linux_bridge.php`.
3. Envia heartbeat para cada um.
4. Cria um job de teste.
5. Faz poll com cada agente.
6. Completa o job com o primeiro agente.
7. Remove todos os dados de teste (a menos que `--keep-data` seja usado).

Resultado:
```
Autenticacao agente #17: OK
Autenticacao agente #18: OK
Autenticacao agente #19: OK
Heartbeat agente #17: OK
Heartbeat agente #18: OK
Heartbeat agente #19: OK
Job de teste criado: #3
Poll agente #17: OK (puxou o job)
Poll agente #18: OK (fila vazia ou job ja pego)
Poll agente #19: OK (fila vazia ou job ja pego)
Complete job #3 com agente #17: OK
```

### 9.4 Correcoes durante os testes

- **`includes/config/automation_config.json`**: removido BOM no inicio do arquivo que fazia `json_decode()` retornar `null`, causando "Automacao desativada no GLPI.".
- **`includes/classes/AutomationAgent.php`**: corrigido `save()` para que `is_active` padrao seja `true` quando nao informado, evitando que agentes criados via API ficassem inativos.

## 10. Arquivos alterados e novos

| Arquivo | Tipo |
|---|---|
| `database/migrations/20260617_create_automation_agents.sql` | Novo |
| `database/migrations/20260617_alter_automation_agents_mask_size.sql` | Novo |
| `database/migrations/tests/test_multi_agent.php` | Novo |
| `includes/classes/AutomationAgent.php` | Novo |
| `includes/classes/AutomationQueue.php` | Alterado |
| `includes/api/automation/linux_bridge.php` | Alterado |
| `includes/api/admin/admin_automation.php` | Alterado |
| `includes/partials/admin_automation_panel.php` | Alterado |
| `includes/js/admin_automation.js` | Alterado |

## 11. Ajustes de UX adicionais (sessao e botoes toggle)

### 11.1 Botões toggle ativo/inativo em amarelo/dourado

Classe utilitaria criada em `includes/css/app.css`: `.btn-toggle-state`.

Botões atualizados:
- `includes/js/admin_automation.js` (regras e agentes)
- `includes/js/admin_scheduled_tasks.js` (tarefas agendadas)
- `users.php` (ativar/desativar usuario)
- `includes/partials/admin_workflow_panel.php` (status de workflow)

### 11.2 Erro apos timeout de sessao

Problema: apos a sessao ser derrubada por inatividade, o navegador exibia erro ao tentar fazer login novamente, exigindo Ctrl+F5 ou limpeza de cache.

Correcoes:
- `index.php`: headers anti-cache na pagina de login.
- `includes/security.php`: cache-bust (`_t=<timestamp>`) na URL de redirect apos timeout.
- `index.php`: novo CSRF token gerado quando detectado timeout.
- Mensagem "Sessao encerrada" removida da tela de login.

### 11.3 Toast de recuperacao de senha

- `includes/js/toast.js`: toast centralizado na tela, inclusive na pagina de login.
- `includes/js/script.js`: mensagem de sucesso da recuperacao aumentada para **12 segundos**.

### 11.4 Teste de sessao

Script: `database/migrations/tests/test_session_timeout_full.php`

Resultado:
```
[TESTE] Login inicial OK.
[TESTE] Sessao forcada para expirada
[TESTE] HTTP code: 302
[TESTE] Redirect URL: http://localhost/glpi/Index.php?_t=1781732974
[TESTE] OK: redirect possui cache-bust.
[TESTE] OK: pagina de login carregou corretamente.
[TESTE] OK: login apos timeout funcionou sem Ctrl+F5.
```

## 12. Proximos passos sugeridos

- Implementar **vinculo de regras a agentes**: no Construtor de automacao, permitir escolher quais agentes podem executar cada regra, populando `automation_jobs.agent_id`.
- Implementar filtro por **capabilities**: regras exigem capabilities especificas e apenas agentes com essas capabilities puxam os jobs.
- Remover completamente o fallback da chave global apos migracao dos agentes em producao.
