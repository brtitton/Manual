# Checkpoint — 11/07/2026

Ponto de parada da sessão de desenvolvimento. Último status registrado antes da interrupção.

---

## ✅ Concluído nesta sessão

### Visibilidade global
- Criado `includes/helpers/visibility.php` com `app_vis_is_on()`.
- Aplicado ao `includes/components/sidebar.php` e `includes/partials/admin_panel_visibility.php`.
- Ajustado `includes/js/admin.js` para expandir apenas accordions principais ao clicar nos cards da administração.

### Contratos Importados — envio de e-mail
- Criadas migrations para colunas faltantes em `contratos_email_template`:
  - `20260711_0002_contratos_template_missing_cols.sql`
  - `20260711_contratos_template_modo_cols.sql`
- Criada migration `20260711_0003_contratos_template_confirmacao_email.sql` com template interno `_confirmacao_email` (cabeçalho azul).
- Criada rotina automática `contratos_ensure_confirmacao_email_template()` em `includes/helpers/email_template.php`.
- Alterado `includes/api/contratos/enviar_email_contrato.php` para usar o template interno automaticamente.
- Alterado `includes/api/contratos/salvar_template.php` para garantir o template ao listar no painel.
- Alterado `includes/api/contratos/listar_contratos.php` para retornar `email_confirmado` consultando `email_confirmados`.
- Alterado `includes/js/admin_contratos_envio.js` para exibir a coluna **"E-mail Confirmado"** na grid.

### Documentação
- Criados:
  - `docs/procedimentos/solicitacao_recuperacao_senha.md`
  - `docs/procedimentos/chamado_solicitacao_senha.md`
  - `docs/procedimentos/envio_email_contratos_importados.md`

### Versionamento
- Commit local realizado: `95e92f9`.
- `.gitignore` atualizado para ignorar `*.heapsnapshot` e `includes/docs/contratos_anexos/`.

---

## ⏳ Pendente

### Push para repositório remoto
- Remote configurado: `origin https://github.com/brtitton/Manual.git`
- Falta autenticação com **Personal Access Token (PAT)** do GitHub.
- Passos para finalizar:
  1. Gerar token em https://github.com/settings/tokens (permissão `repo`).
  2. No terminal do Laragon/Git Bash, dentro de `C:\laragon\www\auto`, executar:
     ```bash
     git push -u origin master
     ```
  3. Usar como usuário `brtitton` e como senha o token gerado.

---

## Observações

- O template `_confirmacao_email` agora é criado automaticamente pelo código quando não existe. Não é mais obrigatório rodar `SOURCE` manualmente em ambientes com o código atualizado.
- A migration `20260711_0003_contratos_template_confirmacao_email.sql` permanece como registro/documentação do schema.
