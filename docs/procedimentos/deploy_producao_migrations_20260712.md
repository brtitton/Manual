# Deploy para Produção — Migrations de 12/07/2026

Este documento descreve o passo a passo para aplicar as migrations criadas na correção de conformidade do projeto.

---

## Resumo das alterações

As seguintes funcionalidades deixaram de criar/alterar tabelas em runtime e passaram a exigir que o schema seja aplicado previamente via migrations:

- Tipos de chamado (`ticket_types`)
- Formulários dinâmicos (`dynamic_forms`, `dynamic_form_fields`, `dynamic_form_field_options`, `dynamic_form_motives`, `ticket_dynamic_answers`, `ticket_dynamic_grid_rows`, `ticket_dynamic_asset_grid_rows`)
- Catálogo técnico (`asset_inventory`, `network_points`)
- Importação de e-mails (`email_ticket_imports`)
- Templates de resposta (`ticket_response_templates`)
- Pesquisa de satisfação (`ticket_satisfaction`)
- Análises de atualização do sistema (`system_update_analyses`)
- Acessos do formulário "novo usuário" (`novo_usuario_acessos`)
- Insígnias de usuários (`usuario_insignias`)

Se as migrations não forem aplicadas antes de atualizar o código, as APIs retornarão erro informando qual migration está pendente.

---

## Passo 1 — Backup

Antes de qualquer alteração, faça backup completo do banco de produção:

```bash
mysqldump -u USUARIO -p -h HOST --single-transaction --routines --triggers NOME_DO_BANCO > backup_$(date +%Y%m%d_%H%M%S).sql
```

Exemplo:

```bash
mysqldump -u root -p -h localhost --single-transaction --routines --triggers cohab_auto > backup_cohab_auto_20260712.sql
```

---

## Passo 2 — Atualizar o código

1. Faça pull da branch `master` no servidor de produção:

   ```bash
   cd /var/www/glpi
   git pull origin master
   ```

2. Confirme que o arquivo `tools/apply_migrations.php` está presente.

---

## Passo 3 — Aplicar as migrations

### Opção A: via script PHP (recomendado)

No servidor de produção, execute:

```bash
cd /var/www/glpi
php tools/apply_migrations.php
```

O script:
- Cria a tabela `applied_migrations` para controle.
- Aplica apenas as migrations que ainda não foram aplicadas.
- Mostra o status de cada migration.

> Em produção, o script detecta automaticamente o ambiente e exige que `GLPI_DB_PASS` ou `AUTO_DB_PASS` esteja configurado. Se as credenciais estiverem em variáveis de ambiente do Apache/Nginx, execute via CLI exportando as variáveis:
>
> ```bash
> export AUTO_DB_PASS="sua_senha"
> export GLPI_DB_PASS="sua_senha"
> php tools/apply_migrations.php
> ```

### Opção B: via linha de comando MySQL

Se preferir aplicar manualmente, execute os arquivos de `database/migrations/` em ordem cronológica:

```bash
cd /var/www/glpi
for f in $(ls database/migrations/*.sql | sort); do
  echo "Aplicando $f"
  mysql -u USUARIO -p -h HOST NOME_DO_BANCO < "$f"
done
```

Exemplo:

```bash
for f in $(ls database/migrations/*.sql | sort); do
  echo "Aplicando $f"
  mysql -u root -p -h localhost cohab_auto < "$f"
done
```

---

## Passo 4 — Verificação

Após aplicar as migrations, verifique se as tabelas e colunas foram criadas corretamente:

```sql
SHOW TABLES LIKE 'ticket_dynamic%';
SHOW TABLES LIKE 'asset_inventory';
SHOW TABLES LIKE 'network_points';
SHOW TABLES LIKE 'email_ticket_imports';
SHOW TABLES LIKE 'ticket_response_templates';
SHOW TABLES LIKE 'ticket_satisfaction';
SHOW TABLES LIKE 'system_update_analyses';
SHOW TABLES LIKE 'novo_usuario_acessos';
SHOW TABLES LIKE 'usuario_insignias';
SHOW COLUMNS FROM ticket_types;
SHOW COLUMNS FROM dynamic_forms;
SHOW COLUMNS FROM dynamic_form_fields;
```

---

## Passo 5 — Testes rápidos

1. Acesse o painel administrativo (`admin.php`).
2. Teste a criação/edição de um tipo de chamado.
3. Teste a abertura de chamado com formulário dinâmico.
4. Verifique se não há erros de "schema desatualizado" nas respostas das APIs (inspecione o console do navegador).

---

## Rollback

Caso seja necessário desfazer as alterações, restaure o backup feito no Passo 1:

```bash
mysql -u USUARIO -p -h HOST NOME_DO_BANCO < backup_cohab_auto_20260712.sql
```

---

## Observações importantes

- As migrations foram tornadas idempotentes e compatíveis com MySQL 5.7 e 8.0.
- Se alguma tabela/coluna já existir em produção (por ter sido criada em runtime anteriormente), a migration irá ignorar e não causará erro.
- A tabela `applied_migrations` é criada automaticamente pelo script e serve apenas para controle interno.
