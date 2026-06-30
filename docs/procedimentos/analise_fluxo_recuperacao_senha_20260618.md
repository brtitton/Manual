# Análise do fluxo de recuperação de senha

> Data da análise: 18/06/2026
> Contexto: conversa sobre falha relatada no fluxo "Esqueceu a senha".
> Status atual: usuário confirmou que e-mails de recuperação e de auditoria estão chegando.

---

## 1. Problema relatado inicialmente

O fluxo esperado era:

1. Clique em "Esqueceu a senha".
2. Aparece tela solicitando o e-mail.
3. Mensagem informando que, se o e-mail existir na base, será encaminhado.
4. E-mail enviado com link para redefinição de senha.

O que estava acontecendo:

- A tela de e-mail aparecia rapidamente e sumia ("piscava").
- O e-mail de recuperação não parecia ser enviado ao usuário.

---

## 2. Arquivos envolvidos no fluxo

| Etapa | Arquivo |
|---|---|
| Tela de login + modal | `Index.php` |
| JavaScript do modal / AJAX | `includes/js/script.js` |
| Endpoint de recuperação | `includes/api/email/enviar_recuperacao.php` |
| Envio SMTP | `includes/api/email/enviar_email_simples.php` |
| Tela de redefinição de senha | `redefinir_senha.php` |
| Log de envios | `includes/classes/EmailLog.php` → `includes/logs/email_dispatch.log` |
| Template de e-mail | `includes/helpers/email_template.php` |
| Configurações SMTP | `includes/classes/SystemMailer.php` + `app_settings` grupo `smtp` |
| Painel de configurações de e-mail | `includes/partials/admin_email_ticket_panel.php` |
| API do log de e-mails | `includes/api/admin/admin_email_log.php` |

---

## 3. Fluxo interno de envio

### 3.1 Frontend

- Usuário clica em "Esqueceu a Senha?".
- Modal abre (`#forgotPasswordModal`).
- Ao enviar, o JS faz `POST` para `includes/api/email/enviar_recuperacao.php` com:
  - `email`
  - `csrf_token`
- Após resposta, fecha o modal e exibe toast.

### 3.2 Backend — `enviar_recuperacao.php`

1. Valida método `POST`.
2. Valida CSRF.
3. Valida formato do e-mail.
4. Busca usuário ativo:
   ```sql
   SELECT id, nome, email FROM usuarios WHERE email = ? AND ativo = 1 LIMIT 1
   ```
5. Se não encontrar, retorna mensagem genérica de sucesso.
6. Gera token (`bin2hex(random_bytes(32))`) com validade de 30 minutos.
7. Invalida tokens antigos do usuário.
8. Insere novo token em `tokens_recuperacao`.
9. Monta link de redefinição:
   ```
   https://<host>/glpi/redefinir_senha.php?token=<token>
   ```
10. Busca cor do tema do usuário (`email_color_for_user`).
11. Monta HTML/texto do e-mail.
12. Registra no log: `EmailLog::record('recovery', 'ini', ...)`.
13. Envia e-mail ao usuário via `enviarEmailSMTP()`.
14. Se falhar: registra `recovery`/`fail` e retorna erro 500.
15. Se ok: registra `recovery`/`ok`.
16. Envia cópia de auditoria para `tihelpdesk@cohab.mg.gov.br`.

### 3.3 Envio SMTP — `enviar_email_simples.php`

- Usa PHPMailer.
- Configuração SMTP vem do banco (`app_settings` grupo `smtp`) ou fallback de `includes/config/email_config.php`.
- Envia o e-mail e registra `event: smtp`, `stage: ok/fail`.

---

## 4. Diagnóstico realizado

### 4.1 Log de envios (`includes/logs/email_dispatch.log`)

Foram encontradas entradas como:

```json
{"event":"smtp","stage":"ok","to":"tihelpdesk@cohab.mg.gov.br","error":null,"extra":{"subject":"[AUDITORIA] Recuperação de senha — Victor Alexandre Fernandes"}}
```

Observações:

- A **cópia de auditoria** chegou ao suporte.
- **Não havia entradas `event: recovery`** visíveis no trecho de log analisado.
- Isso inicialmente indicou que o envio ao usuário poderia não estar sendo registrado.

### 4.2 Hipóteses levantadas

1. **Bloqueio do servidor de e-mail para destinatários externos** — como a cópia interna chegava, mas o e-mail do usuário não, suspeitou-se de bloqueio para domínios externos (@gmail, @outlook etc.).
2. **Código em produção diferente do repositório** — caso a cópia de auditoria estivesse sendo enviada independentemente do envio ao usuário.
3. **Log `recovery` não estava sendo gravado** por algum motivo, embora o envio ocorresse.
4. **E-mail do usuário indo para spam/lixeira**.

### 4.3 Testes sugeridos

- Verificar `error_log` do PHP/Apache no momento exato da solicitação.
- Testar recuperação com e-mail interno `@cohab.mg.gov.br` e externo `@gmail.com`.
- Usar DevTools (Network) para ver status HTTP e resposta do endpoint.
- Consultar `includes/logs/email_dispatch.log` filtrando por `event: recovery`.

---

## 5. Conclusão atual

O usuário confirmou posteriormente que **está recebendo tanto o e-mail de recuperação de senha quanto o de auditoria**.

Isso indica que:

- O fluxo de recuperação está funcional.
- O envio SMTP está operacional.
- A cópia de auditoria e o envio ao usuário estão ocorrendo.

A causa inicial provavelmente foi:

- E-mail parado em spam/lixeira.
- Instabilidade transitória no servidor de e-mail.
- Cache do navegador / CSS fazendo o modal parecer que "piscava".

---

## 6. Melhorias sugeridas (pendentes)

### 6.1 Tela centralizada de "Logs e Atividade"

Criar no painel admin uma seção única com abas:

| Aba | Fonte |
|---|---|
| Envio de E-mails | `includes/logs/email_dispatch.log` |
| E-mails Recebidos | `email_ticket_imports` / n8n |
| Auditoria de Segurança | `audit_logs` |
| Rotinas Internas | `scheduled_tasks` / logs de execução |
| Erros do Sistema | `error_log` do PHP |

Benefícios:

- Investigação de falhas de e-mail em um único lugar.
- Suporte ao usuário mais rápido.
- Identificação de padrões de falha.

### 6.2 Script de debug do fluxo de recuperação

Criar um script PHP isolado (executado via CLI) que simula o fluxo passo a passo:

```bash
php backup/debug_recovery.php usuario@email.com
```

Ele imprimiria:

- Se o usuário foi encontrado.
- Se o token foi gerado.
- Se o link foi montado.
- Configuração SMTP usada.
- Erro exato do PHPMailer, se houver.

---

## 7. Ações pendentes registradas

1. Criar tela centralizada de Logs e Atividade no painel admin.
2. Diagnosticar falha no envio de e-mail de recuperação de senha ao usuário final (resolvido, mas mantido como pendente caso volte a ocorrer).

---

## 8. Referências rápidas

- Testar SMTP: Painel Admin → Configurações do Sistema → E-mail (SMTP).
- Ver log de envios: Painel Admin → Configurações do Sistema → Configurações de Envio de E-mail (n8n, chamados…) → Log de envios.
- Arquivo de log: `includes/logs/email_dispatch.log`.
- Auditoria: Painel Admin → Auditoria.
