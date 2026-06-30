# Conexões de Banco de Dados

> Procedimento para configurar e usar as conexões com os bancos `cohab_auto` (AUTO) e `cohab_chamados` (GLPI).

---

## 1. Visão geral

O sistema AUTO precisa acessar dois bancos de dados MySQL:

| Banco | Finalidade | Acesso recomendado | Variáveis de ambiente |
|-------|-----------|--------------------|------------------------|
| `cohab_auto` | Banco principal da aplicação AUTO | Leitura e escrita | `AUTO_DB_*` |
| `cohab_chamados` | Banco legado/externo do GLPI | **Somente leitura** | `GLPI_DB_*` |

---

## 2. Configuração

Copie `.env.example` para `.env` e preencha as credenciais de ambos os bancos:

```ini
AUTO_DB_HOST=localhost
AUTO_DB_NAME=cohab_auto
AUTO_DB_USER=usuario_auto
AUTO_DB_PASS=senha_forte
AUTO_DB_CHARSET=utf8mb4
AUTO_DB_TIMEZONE=-03:00

GLPI_DB_HOST=localhost
GLPI_DB_NAME=cohab_chamados
GLPI_DB_USER=usuario_glpi_leitura
GLPI_DB_PASS=senha_forte
GLPI_DB_CHARSET=utf8mb4
GLPI_DB_TIMEZONE=-03:00
```

> **Recomendação de segurança:** o usuário do GLPI deve ter permissões apenas de `SELECT` nas tabelas necessárias. Nunca use usuário com permissões de `INSERT`, `UPDATE`, `DELETE`, `ALTER` ou `DROP` no banco GLPI a partir do AUTO.

---

## 3. Como usar no código

### 3.1 Conexão padrão (AUTO)

```php
<?php
require_once __DIR__ . '/../helpers/db.php';

$conn = app_db_connection('auto');
$stmt = $conn->prepare("SELECT * FROM usuarios WHERE id = :id");
$stmt->execute([':id' => $id]);
```

### 3.2 Conexão com o GLPI

```php
<?php
require_once __DIR__ . '/../helpers/db.php';

$connGlpi = app_db_connection('glpi');
$stmt = $connGlpi->prepare("SELECT * FROM glpi_tickets WHERE id = :id");
$stmt->execute([':id' => $id]);
```

### 3.3 Compatibilidade legada

Códigos antigos que usam:

```php
require_once __DIR__ . '/includes/config/database.php';
$db = new Database();
$conn = $db->getConnection();
```

continuam funcionando e apontam para o banco AUTO (`cohab_auto`), pois `includes/config/database.php` carrega a nova classe `Database` com as configurações padrão.

---

## 4. Isolamento de schema

- O AUTO **não deve** criar, alterar ou excluir tabelas no banco GLPI.
- Toda necessidade de escrita no GLPI deve ser feita por API oficial do GLPI ou por um processo separado e auditado.
- Tabelas com prefixo `glpi_plugin_automationstudio_*` que hoje residem no mesmo banco devem ser avaliadas: se pertencem ao domínio do AUTO, considerar migrá-las para `cohab_auto`.

---

## 5. Migrations

- Alterações no schema do AUTO devem seguir o padrão `YYYYMMDD_descricao.sql` em `database/migrations/`.
- Não altere o schema do GLPI via código do AUTO.
- O schema base está em `database/db_install.sql` e deve ser mantido atualizado.

---

## 6. Segurança

- Sempre use prepared statements.
- Nunca concatene valores diretamente em queries.
- Valide permissões do usuário de banco antes de implantar.
- Não versione `.env` nem `database.local.php`.
