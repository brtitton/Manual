# Revisao de rotas PHP - 2026-06-07

Contexto: revisao apos ajustes de exportacao, KB, atualizacao modular e consolidacao gradual de permissoes.

## Ajustes aplicados nesta revisao

- `includes/api/chamados/admin_create_ticket.php`: passou a exigir `POST` e CSRF via `X-CSRF-Token`.
- `includes/js/admin.js`: chamada de criacao administrativa de chamado agora envia `X-CSRF-Token`.
- `includes/api/usuarios/excluir_usuario.php`: acao destrutiva restringida a `POST`; token CSRF em URL nao e mais aceito.
- `system_modular_update.php` e `includes/js/modular-update.js`: etapa final da atualizacao modular passa a marcar a etapa 4 como concluida e usa cards de resultado padronizados.
- `kb.php` e `kb_article.php`: cabecalhos/acesso administrativo ajustados para `material-symbols-outlined` e fonte local correspondente.

## Rotas com protecao confirmada por helper central

- Administracao tecnica/exportacoes:
  - `includes/api/admin/admin_project_export.php`
  - `includes/api/admin/admin_database_export.php`
  - `includes/api/admin/admin_database_diff.php`
  - `includes/api/admin/admin_database_usage_inventory.php`
  - `includes/api/admin/admin_module_detail_inventory.php`
  - `includes/api/admin/admin_update_package_export.php`
  - `includes/api/admin/modular_update_api.php`
  - `includes/api/admin/technical_exports_access.php`
- Chamados principais:
  - `includes/api/chamados/assumir-chamado.php`
  - `includes/api/chamados/atualizar_status.php`
  - `includes/api/chamados/atualizar_urgencia.php`
  - `includes/api/chamados/enviar_chamado_email.php`
  - `includes/api/chamados/getChamado.php`
  - `includes/api/chamados/salvar_mensagem_chat.php`
  - `includes/api/chamados/v2_detail.php`
  - `includes/api/chamados/v2_list.php`
- Base de conhecimento de leitura:
  - `includes/api/kb/buscar_artigos.php`
  - `includes/api/kb/listar_aplicacoes.php`
  - `includes/api/kb/listar_categorias.php`
  - `includes/api/kb/visualizar_artigo.php`
  - `includes/api/kb/preview_anexo.php`
  - `includes/api/kb/download_anexo.php`
- Usuarios:
  - `includes/api/usuarios/atualizar_usuario.php`
  - `includes/api/usuarios/excluir_usuario.php`
  - `includes/api/usuarios/listar_usuarios.php`
  - `includes/api/usuarios/upload_profile_photo.php`

## Rotas com acesso externo intencional

Estas rotas nao devem ganhar sessao comum sem revisar integracoes:

- `includes/api/n8n/n8n_password_tasks.php`
- `includes/api/n8n/n8n_periodos_usuarios.php`
- rotas de recuperacao de senha/e-mail usadas antes do login.

Acao recomendada: manter token/chave propria para integracoes n8n e documentar o uso no servidor.

## Pontos que ainda merecem revisao controlada

- Rotas administrativas antigas que usam helpers especificos, mas nao exibem marcadores simples de sessao no scan:
  - `includes/api/admin/admin_scheduled_tasks.php`
  - `includes/api/admin/admin_sla_rules.php`
  - `includes/api/admin/admin_system_manifest.php`
  - `includes/api/admin/admin_technical_catalogs.php`
- Rotas antigas de notificacoes e usuarios:
  - `includes/api/notificacoes/admin_announcements_create.php`
  - `includes/api/notificacoes/admin_notifications_create.php`
  - `includes/api/usuarios/salvar_usuario.php`
- Rotas de tipos de chamado:
  - `includes/api/tipos_chamado/ticket_types_api.php`
  - `includes/api/tipos_chamado/ticket_types_motivos_save.php`

## Regra de continuidade

Para proximas revisoes, priorizar:

1. Rotas com upload.
2. Rotas que executam comandos ou geram arquivos.
3. Rotas administrativas antigas acessadas diretamente.
4. Rotas sem CSRF em POST real.

## Observacoes da revisao complementar

- `export_project.php` ainda usa o endpoint legado `includes/api/admin/export_project.php`.
- `admin.php` / Check Servidor usa o endpoint principal `includes/api/admin/admin_project_export.php`.
- Ambos usam `ProjectArchiveExporter`, mas os fluxos de listagem/download ainda sao separados por compatibilidade. Nao unificar sem decisao explicita.
- Teste visual em `kb.php?admin=1`, `kb_article.php?id=4` e `system_modular_update.php` foi limitado porque o navegador de teste redirecionou para `Index.php` por falta de sessao autenticada.
- O scan textual marca falsos positivos em arquivos que usam `PDO::exec` para criar/ajustar tabelas; isso nao equivale a execucao de comando do sistema.

## Revisao complementar de upload/comando

Rotas com upload revisadas como protegidas por login/perfil e CSRF:

- `includes/api/admin/admin_database_diff.php`
- `includes/api/admin/admin_system_update.php`
- `includes/api/admin/admin_technical_catalogs.php`
- `includes/api/admin/modular_update_api.php`
- `includes/api/kb/upload_anexo.php`
- `includes/api/notificacoes/admin_announcements_create.php`
- `includes/api/usuarios/upload_profile_photo.php`

Rotas marcadas por `exec` no scan, mas sem execucao de comando do sistema:

- `includes/api/admin/admin_system_update_db.php`: usa `PDO::exec`/DDL controlado.
- `includes/api/admin/admin_technical_catalogs.php`: usa `PDO::exec`/DDL controlado.
- `includes/api/chamados/v2_templates.php`: usa `PDO::exec` para garantir tabela.
- `includes/api/formularios/admin_dynamic_forms.php`: usa `PDO::exec` para garantir schema.
- `includes/api/formularios/admin_dynamic_form_migrations.php`: usa `PDO::exec` para garantir schema.
- `includes/api/tipos_chamado/ticket_types_api.php`: usa `PDO::exec` para garantir colunas/schema.
- `includes/api/usuarios/novo_usuario_acessos.php`: usa `PDO::exec` para garantir tabela.

Rota externa intencional:

- `includes/api/n8n/n8n_password_tasks.php`: sem sessao comum por desenho, protegida por token Bearer/`X_N8N_TOKEN`.
- `includes/api/n8n/n8n_email_tickets.php`: sem sessao comum por desenho, protegida por token Bearer/`X_N8N_TOKEN`; valida remetente, duplicidade por `message_id`, extensao/MIME basico de anexos e registra auditoria.

Itens locais nao rastreados avaliados:

- `.claude/`: artefatos locais de ferramenta. Nao deve ir para producao nem pacote oficial.
- `.mcp.json`: configuracao local de MCP. Nao deve ir para producao; contem dados de conexao local.
- `includes/quarantine/`: quarentena tecnica. Manter localmente enquanto revisa, mas nao publicar como funcionalidade.
- `logs/`: runtime/log local. Manter fora do versionamento, exceto regra de protecao se o diretorio for criado no servidor.
