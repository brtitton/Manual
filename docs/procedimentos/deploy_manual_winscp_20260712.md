# Deploy Manual via WinSCP — 12/07/2026

> Use este documento quando não houver `git` no servidor de produção e o deploy for feito por upload manual de arquivos (WinSCP / FTP).

---

## 1. Backup obrigatório

Antes de qualquer coisa, faça backup completo do banco de produção:

```bash
mysqldump -u USUARIO -p -h HOST --single-transaction --routines --triggers NOME_DO_BANCO > backup_cohab_auto_20260712_$(date +%H%M%S).sql
```

Exemplo:

```bash
mysqldump -u root -p -h localhost --single-transaction --routines --triggers cohab_auto > backup_cohab_auto_20260712_120000.sql
```

Também faça backup da pasta do projeto (compacte ou copie para outro local).

---

## 2. Arquivos que precisam ser enviados

Foram alterados/criados **94 arquivos** no total. Um arquivo ZIP já foi gerado localmente com todos eles, preservando a estrutura de pastas:

```
backup/deploy_20260712.zip
```

Use esse ZIP no WinSCP para extrair os arquivos diretamente na pasta do projeto no servidor, ou envie os arquivos individualmente conforme a lista abaixo.

### Arquivos novos (precisam ser criados no servidor)

```
database/migrations/20260712_asset_inventory_and_network_points.sql
database/migrations/20260712_dynamic_form_answers_and_migrations.sql
database/migrations/20260712_dynamic_form_grid_rows.sql
database/migrations/20260712_dynamic_forms_schema.sql
database/migrations/20260712_email_ticket_imports.sql
database/migrations/20260712_novo_usuario_acessos.sql
database/migrations/20260712_system_update_analyses.sql
database/migrations/20260712_ticket_response_templates.sql
database/migrations/20260712_ticket_satisfaction.sql
database/migrations/20260712_ticket_types_catalog_and_visibility.sql
database/migrations/20260712_usuario_insignias.sql
docs/procedimentos/deploy_producao_migrations_20260712.md
docs/procedimentos/deploy_manual_winscp_20260712.md
docs/procedimentos/excecoes_funcoes_shell.md
docs/procedimentos/ticketdb_legacy_security.md
includes/css/components/perf-toggle.css
tools/apply_migrations.php
```

### Arquivos modificados (precisam ser sobrescritos no servidor)

#### Raiz do projeto
```
AGENTS.md
admin.php
analytic.php
chamados.php
export_project.php
gerar_senha.php
home.php
index.php
kb.php
kb_article.php
notify.php
openticket.php
profile.php
redefinir_senha.php
relatorios.php
senha_chamado.php
users.php
```

#### Pasta chamados_v2/
```
chamados_v2/abrir.php
chamados_v2/dashboard.php
chamados_v2/detalhe.php
chamados_v2/index.php
chamados_v2/satisfaction.php
chamados_v2/tecnico.php
```

#### Migrations modificadas
```
database/migrations/20260707_0002_whatsapp_contratos_unicidade.sql
```

#### APIs (includes/api/)
```
includes/api/admin/admin_app_settings.php
includes/api/admin/admin_system_update.php
includes/api/admin/admin_system_update_db.php
includes/api/admin/admin_technical_catalogs.php
includes/api/admin/api_admin_terminal.php
includes/api/admin/env_sql_compare.php
includes/api/admin/workflow_admin.php
includes/api/chamados/atualizar_status.php
includes/api/chamados/v2_satisfaction.php
includes/api/chamados/v2_templates.php
includes/api/contratos/confirmar_email.php
includes/api/contratos/confirmar_recebimento.php
includes/api/contratos/enviar_email_contrato.php
includes/api/contratos/importar_planilha.php
includes/api/email/enviar_recuperacao.php
includes/api/formularios/admin_dynamic_form_migrations.php
includes/api/formularios/admin_dynamic_forms.php
includes/api/formularios/render_step3_html.php
includes/api/kb/sugestoes_chamado.php
includes/api/n8n/n8n_email_tickets.php
includes/api/tipos_chamado/ticket_types_api.php
includes/api/usuarios/enviar_email_usuario.php
includes/api/usuarios/novo_usuario_acessos.php
```

#### Classes (includes/classes/)
```
includes/classes/Auth.php
includes/classes/PerformanceProfiler.php
includes/classes/ScheduledTasks.php
includes/classes/TicketPasswordReset.php
```

#### Componentes e partials
```
includes/components/sidebar.php
includes/components/user_theme.php
includes/partials/admin_automation_panel.php
includes/partials/admin_email_ticket_panel.php
includes/partials/admin_env_compare_panel.php
includes/partials/admin_module_zip_panel.php
includes/partials/admin_n8n_webhooks_panel.php
includes/partials/admin_performance_panel.php
includes/partials/admin_registry_audit_panel.php
includes/partials/admin_server_check_panel.php
includes/partials/admin_templates_panel.php
includes/partials/admin_webhook_manager_panel.php
includes/partials/admin_workflow_panel.php
```

#### CSS
```
includes/css/app.css
includes/css/app.min.css
includes/css/automationstudio.css
includes/css/color-picker.css
includes/css/pages/chamados-v2-detalhe.css
includes/css/pages/profile.css
```

#### Helpers
```
includes/helpers/email_opening.php
includes/helpers/email_template.php
includes/helpers/theme_helper.php
```

#### JavaScript
```
includes/js/admin_automation.js
includes/js/admin_contratos_envio.js
includes/js/admin_usuarios_envio.js
includes/js/admin_webhook_manager.js
```

---

## 3. Como enviar pelo WinSCP

### Opção rápida — usar o ZIP `backup/deploy_20260712.zip`

1. Abra o WinSCP e conecte-se ao servidor de produção.
2. No lado local, navegue até `C:\laragon\www\auto\backup` e localize `deploy_20260712.zip`.
3. No lado remoto, navegue até a pasta do projeto (ex.: `/var/www/glpi` ou `/var/www/html/glpi`).
4. Arraste o arquivo ZIP para a pasta raiz do projeto no servidor.
5. Acesse o servidor via SSH (PuTTY) e execute:

   ```bash
   cd /var/www/glpi
   unzip -o deploy_20260712.zip
   ```

   > O parâmetro `-o` sobrescreve os arquivos existentes sem perguntar.

6. Verifique se os arquivos foram extraídos nas pastas corretas.

### Opção manual — arquivo por arquivo

1. Abra o WinSCP e conecte-se ao servidor de produção.
2. No lado local, navegue até `C:\laragon\www\auto`.
3. No lado remoto, navegue até a pasta do projeto.
4. Para cada arquivo da lista acima:
   - Localize o arquivo no WinSCP.
   - Arraste-o para a pasta correspondente no servidor.
   - Confirme a substituição quando perguntado.

> Dica: selecione todos os arquivos de uma pasta de uma só vez (Ctrl+Clique) e arraste em lote.

---

## 4. Aplicar as migrations no banco de produção

### Opção A — usar o script PHP (mais fácil)

1. Envie o arquivo `tools/apply_migrations.php` para a pasta `tools/` do servidor.
2. Acesse o servidor via SSH (PuTTY) e execute:

   ```bash
   cd /var/www/glpi
   php tools/apply_migrations.php
   ```

   Se der erro de senha, execute exportando as credenciais:

   ```bash
   cd /var/www/glpi
   export AUTO_DB_PASS="sua_senha"
   export GLPI_DB_PASS="sua_senha"
   php tools/apply_migrations.php
   ```

### Opção B — rodar migrations manualmente no phpMyAdmin

1. Acesse o phpMyAdmin do servidor de produção.
2. Selecione o banco `cohab_auto`.
3. Vá na aba **SQL**.
4. Abra cada arquivo `.sql` de `database/migrations/` na ordem abaixo e cole o conteúdo na aba SQL:

   ```
   20260617_alter_automation_agents_mask_size.sql
   20260617_create_automation_agents.sql
   20260630_add_cidade_sgh_boleto_webhook_recebidos.sql
   20260630_add_numero_prestacao_sgh_boleto_webhook_recebidos.sql
   20260704_0001_contratos_retencao.sql
   20260704_0002_contratos_email_template.sql
   20260706_0001_contratos_retencao_por_canal.sql
   20260706_0002_email_confirmados.sql
   20260706_0003_status_email_aguardando.sql
   20260707_0002_whatsapp_contratos_unicidade.sql
   20260710_add_status_contrato_whatsapp_contratos.sql
   20260710_whatsapp_contratos_paridade_glpi.sql
   20260711_0002_contratos_template_missing_cols.sql
   20260711_0003_contratos_template_confirmacao_email.sql
   20260711_contratos_template_modo_cols.sql
   20260712_asset_inventory_and_network_points.sql
   20260712_dynamic_form_answers_and_migrations.sql
   20260712_dynamic_form_grid_rows.sql
   20260712_dynamic_forms_schema.sql
   20260712_email_ticket_imports.sql
   20260712_novo_usuario_acessos.sql
   20260712_system_update_analyses.sql
   20260712_ticket_response_templates.sql
   20260712_ticket_satisfaction.sql
   20260712_ticket_types_catalog_and_visibility.sql
   20260712_usuario_insignias.sql
   ```

5. Clique em **Go** / **Executar** para cada um.

---

## 5. Verificações pós-deploy

Execute estas queries no phpMyAdmin para confirmar que as tabelas foram criadas:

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
```

Verifique também as colunas novas em `ticket_types`:

```sql
SHOW COLUMNS FROM ticket_types;
```

As colunas `description`, `responsible_group`, `form_type`, `dynamic_form_id`, `allow_confidential`, `visibility_mode`, `visibility_groups` e `visibility_users` devem aparecer.

---

## 6. Testes no sistema

1. Abra o painel administrativo (`admin.php`) no navegador.
2. Crie ou edite um tipo de chamado.
3. Abra a tela de abertura de chamado e teste um formulário dinâmico.
4. Verifique o console do navegador (F12) procurando erros de API.

Se aparecer alguma mensagem do tipo "Schema desatualizado. Aplique a migration...", significa que alguma migration ainda não foi aplicada no banco.

---

## 7. Rollback

Se algo der errado:

1. Restaure o banco com o backup do Passo 1:

   ```bash
   mysql -u USUARIO -p -h HOST NOME_DO_BANCO < backup_cohab_auto_20260712_120000.sql
   ```

2. Restaure os arquivos do projeto a partir do backup feito antes do upload.

---

## Observações

- As migrations foram tornadas idempotentes: se alguma tabela/coluna já existir, a migration ignora sem erro.
- Não envie o arquivo `.env` — ele deve ser configurado apenas no servidor local e está no `.gitignore`.
- Não envie dumps SQL (`*.sql`) que não estejam em `database/migrations/`.
