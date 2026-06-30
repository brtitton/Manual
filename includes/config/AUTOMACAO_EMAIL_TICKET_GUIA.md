# Automação E-mail → Chamado (tihelpdesk@cohab.mg.gov.br)

**Documento operacional** — passo a passo completo para colocar em produção.

---

## 1. VISÃO GERAL DO FLUXO

```
[Caixa IMAP tihelpdesk@cohab.mg.gov.br]
            │
            │ n8n monitora a cada 1–5 min
            ▼
[Workflow n8n: IMAP Trigger → HTTP Request POST]
            │
            │ POST JSON + Bearer token
            ▼
[GLPI: includes/api/n8n/n8n_email_tickets.php]
            │
            │   - Valida token
            │   - Deduplica por message_id
            │   - Cria chamado
            │   - Vincula usuário (se cadastrado)
            │   - Salva anexos
            │   - Registra TicketHistory + ticket_logs
            │   - Notifica admins/técnicos
            │
            ▼
[Banco: chamados + email_ticket_imports + ticket_history]
            │
            ▼
[E-mail de confirmação ao remetente]
```

---

## 2. O QUE JÁ ESTÁ IMPLEMENTADO ✅

| Componente | Arquivo | Status |
|---|---|---|
| Endpoint REST | `includes/api/n8n/n8n_email_tickets.php` | ✅ Pronto |
| Tabela de imports | `email_ticket_imports` (dedup, status, payload) | ✅ Migration aplicada |
| Tabela de logs | `ticket_logs` | ✅ Pronta |
| Painel admin | `configuracoes.php` → aba "E-mail → Chamado" | ✅ Pronto |
| Lista de imports | `includes/api/admin/email_imports_list.php` | ✅ Pronto |
| Token configurável | `AppSettings.email_ticket_token` + fallback `n8n_config.php` | ✅ Pronto |
| Migration SQL | `includes/config/sql/20260609_email_ticket_imports.sql` | ✅ Pronta |
| Notificação interna | Solicitante + admins + técnicos | ✅ Pronta |
| E-mail de confirmação | SMTP via `SystemMailer` | ✅ Pronto |
| Suporte a anexos | multipart + base64 (10 MB, ext. whitelist) | ✅ Pronto |

---

## 3. O QUE FALTA — CHECKLIST DE GO-LIVE

### 3.1. Servidor n8n (infraestrutura)

- [ ] **Instalar n8n** em servidor próprio (Docker recomendado)
  ```bash
  docker run -d --name n8n \
    -p 5678:5678 \
    -e GENERIC_TIMEZONE="America/Sao_Paulo" \
    -e TZ="America/Sao_Paulo" \
    -v n8n_data:/home/node/.n8n \
    n8nio/n8n
  ```
- [ ] Acesso externo configurado (proxy reverso + HTTPS)
- [ ] Criar usuário admin do n8n e habilitar autenticação

### 3.2. Caixa de e-mail IMAP

- [ ] Confirmar **credenciais IMAP** de `tihelpdesk@cohab.mg.gov.br`:
  - Servidor IMAP: `_______________`
  - Porta: `993` (SSL) ou `143` (STARTTLS)
  - Usuário: `tihelpdesk@cohab.mg.gov.br`
  - Senha: (com TI) — **não usar senha pessoal, criar conta de serviço**
- [ ] **Senha de aplicativo** se for Microsoft/Google (2FA não funciona com IMAP padrão)
- [ ] Confirmar que a caixa **não está sendo monitorada por outro sistema** (evita conflitos)

### 3.3. Configuração no GLPI (admin)

- [ ] Logar como **dev/admin** em `https://ti.cohab.mg.gov.br/glpi/configuracoes.php`
- [ ] Aba **"E-mail → Chamado"**:
  - [ ] **Habilitar** o toggle
  - [ ] **Caixa monitorada**: `tihelpdesk@cohab.mg.gov.br`
  - [ ] **Token**: clique em "Gerar aleatório" (64 caracteres hex)
  - [ ] Clique em **"Copiar URL do endpoint"** — anote para o n8n
  - [ ] Clique em **"Copiar token"** — anote para o n8n
  - [ ] **Salvar** configurações

### 3.4. Workflow n8n

- [ ] Importar workflow:
  - Existe template em `includes/config/n8n_email_ticket_workflow.md`
- [ ] Nó **IMAP Email**:
  - Host/Porta/Usuário/Senha (passo 3.2)
  - Mailbox: `INBOX`
  - Polling: a cada 2 minutos
  - Mark as read: ✅ (evita processar duas vezes)
- [ ] Nó **HTTP Request**:
  - Method: `POST`
  - URL: (copiada do passo 3.3)
  - Authentication: `Header Auth` → Header Name: `Authorization`, Value: `Bearer <token>`
  - Body: JSON com mapeamento:
    ```json
    {
      "message_id": "{{ $json.messageId }}",
      "from_email": "{{ $json.from.value[0].address }}",
      "from_name":  "{{ $json.from.value[0].name }}",
      "subject":    "{{ $json.subject }}",
      "body_text":  "{{ $json.text }}",
      "received_at":"{{ $json.date }}",
      "priority":   "media"
    }
    ```
- [ ] **Anexos**: adicionar nó "Move Binary Data" + array `attachments[]` se quiser suporte
- [ ] **Ativar workflow** (toggle no canto superior direito)

### 3.5. Testes (obrigatório antes de produção)

- [ ] **Teste 1 — Endpoint funcionando**: usar botão "Testar webhook" no painel
- [ ] **Teste 2 — E-mail manual**: enviar e-mail para `tihelpdesk@...` de uma conta pessoal
  - Verificar: chamado criado, histórico, e-mail de confirmação recebido
- [ ] **Teste 3 — Deduplicação**: reencaminhar o mesmo e-mail → não deve criar chamado duplicado
- [ ] **Teste 4 — Anexo**: enviar e-mail com PDF e PNG
  - Verificar arquivos em `chamados_v2/uploads/<id>/`
- [ ] **Teste 5 — Usuário cadastrado**: enviar de e-mail que existe em `usuarios.email`
  - Verificar: campo `usuario_id` preenchido no chamado
- [ ] **Teste 6 — Notificação**: técnicos recebem notificação interna no sistema?
- [ ] **Teste 7 — Auto-resposta**: o remetente recebe e-mail de confirmação?

### 3.6. Monitoramento contínuo

- [ ] Verificar painel **"Últimos e-mails processados"** em `configuracoes.php`:
  - Status `created` (verde), `duplicate` (amarelo), `error` (vermelho)
- [ ] Configurar alerta no n8n para **falhas consecutivas** (mais de 3 erros)
- [ ] Revisar `audit_logs` semanalmente — buscar por `action=email_ticket_created`

---

## 4. ARQUITETURA DETALHADA DO ENDPOINT

### 4.1. Autenticação
```
Authorization: Bearer <token>
        ↓ (fallback)
X-N8N-Token: <token>
```
- Token vem de `AppSettings.email_ticket_token`
- Fallback: `includes/config/n8n_config.php` → `api_token`
- Comparação em tempo constante (`hash_equals`)

### 4.2. Deduplicação
1. Calcula `dedup_hash` = SHA-256 de `message_id` (ou de `from+subject+date` se ausente)
2. Consulta `email_ticket_imports WHERE dedup_hash = ?`
3. Se existir: retorna `{success:true, duplicate:true, ticket_id:<existing>}`

### 4.3. Criação do chamado
- Tabela: `chamados`
- Campos preenchidos:
  - `solicitante` = from_name (ou prefixo do email)
  - `email` = from_email
  - `assunto` = subject (truncado 255)
  - `descricao` = body_text
  - `usuario_id` = match em `usuarios` (se houver)
  - `ticket_type_id` = padrão "E-mail recebido" (criado se não existir)
  - `status` = `'novo'`
  - `prioridade` = `priority` do payload (default `'media'`)
  - `origem` = `'email'`

### 4.4. Anexos
- Decodifica base64 ou recebe multipart
- Valida extensão (whitelist em `n8n_email_tickets.php`)
- Salva em `chamados_v2/uploads/<ticket_id>/`
- Registra em `ticket_attachments`

### 4.5. Histórico e notificações
- `TicketHistory::log()` com `ACTION_CREATION` + payload do e-mail
- `ticket_logs` (try/catch — tabela opcional)
- Notificação interna para:
  - Usuário solicitante (se cadastrado)
  - Todos os técnicos do tipo de chamado
  - Admins (se configurado)

### 4.6. E-mail de confirmação
- Disparado **após commit** (fora da transação)
- Template HTML em `SystemMailer::sendTicketConfirmation()`
- Inclui: número do chamado, link de acompanhamento, prazo

---

## 5. SEGURANÇA

| Camada | Mecanismo |
|---|---|
| Transport | HTTPS obrigatório (servidor de produção) |
| Auth | Bearer token 64 caracteres (gerado por `random_bytes(32)`) |
| Rate limit | n8n controla cadência (polling 2 min) |
| Dedup | SHA-256 em tabela com índice único |
| Input | Tipo MIME validado, tamanho máx 10 MB por anexo |
| SQL | PDO prepared statements em 100% das queries |
| Audit | `audit_logs` registra cada criação |

---

## 6. TROUBLESHOOTING

### Sintoma: "Token inválido" (HTTP 401)
- Verificar token em `configuracoes.php` × token no nó HTTP do n8n
- Header correto: `Authorization: Bearer <token>` (com espaço)

### Sintoma: "Erro de banco" (HTTP 500)
- Confirmar migration aplicada: `SELECT * FROM email_ticket_imports LIMIT 1`
- Verificar log do PHP: `C:\laragon\bin\php\php-8.2.x\logs\` ou `/var/log/php/error.log`

### Sintoma: Chamado criado mas anexo vazio
- Verificar permissão de escrita em `chamados_v2/uploads/`
- Tamanho do anexo no `php.ini`: `upload_max_filesize=15M`, `post_max_size=20M`

### Sintoma: E-mail não chega na confirmação
- Aba SMTP em `configuracoes.php` — clicar "Testar SMTP"
- Verificar firewall do servidor → porta 587/465 liberada

### Sintoma: Múltiplos chamados para o mesmo e-mail
- Workflow do n8n marcou como "lido" ? Se não, vai reler
- Cache do dedup pode estar com hash diferente — verificar `message_id` recebido

---

## 7. ROTEIRO DE IMPLANTAÇÃO (PASSO A PASSO)

**Dia 1 — Infraestrutura**
1. Provisionar VM Linux para n8n
2. Instalar Docker + n8n
3. Configurar HTTPS (Let's Encrypt)
4. Criar conta de serviço `tihelpdesk@cohab.mg.gov.br` (TI faz isso)

**Dia 2 — GLPI**
1. Aplicar migration `20260609_email_ticket_imports.sql` (✅ já aplicada)
2. Configurar painel `configuracoes.php` → "E-mail → Chamado"
3. Gerar token, anotar URL+token

**Dia 3 — n8n**
1. Importar workflow
2. Configurar credenciais IMAP
3. Configurar HTTP Request com token
4. Ativar workflow em modo teste

**Dia 4 — Testes**
1. Bateria de testes 3.5 (7 testes)
2. Documentar resultado em planilha
3. Ajustes finos no template de e-mail de confirmação

**Dia 5 — Produção**
1. Comunicar usuários por e-mail interno
2. Atualizar página de "Como abrir chamado" no manual
3. Monitorar primeiras 24h via painel admin
4. Reunião de retrospectiva semana seguinte

---

## 8. ARQUIVOS-CHAVE (REFERÊNCIA)

```
includes/
├── api/
│   ├── n8n/
│   │   ├── n8n_email_tickets.php          ← Endpoint principal
│   │   └── disparar_webhook.php           ← Outros disparos n8n
│   └── admin/
│       ├── email_imports_list.php         ← Lista de imports (admin)
│       └── salvar_configuracoes.php       ← Salva config E-mail/SMTP
├── classes/
│   ├── N8nClient.php                      ← Cliente HTTP para n8n
│   ├── SystemMailer.php                   ← Envia confirmação
│   └── TicketHistory.php                  ← Registra histórico
├── config/
│   ├── n8n_config.php                     ← Fallback do token
│   ├── n8n_email_ticket_workflow.md       ← Template workflow n8n
│   └── sql/
│       └── 20260609_email_ticket_imports.sql
└── partials/
    └── admin_automation_panel.php         ← Painel automação API Linux
```

---

## 9. CHECKLIST FINAL ANTES DE ATIVAR

- [ ] Endpoint responde em HTTPS (testar com `curl`)
- [ ] Token tem 64 caracteres hex
- [ ] Migration `email_ticket_imports` aplicada em produção
- [ ] Conta IMAP criada e testada
- [ ] n8n rodando com HTTPS
- [ ] Workflow ativo e testado
- [ ] SMTP do GLPI funcionando (e-mail de confirmação)
- [ ] Painel admin mostrando "Habilitado" em verde
- [ ] Pelo menos 3 testes manuais com sucesso
- [ ] Plano de rollback documentado (basta desativar o workflow no n8n)

---

**Última revisão**: 2026-06-10
**Responsável técnico**: Marconi Titton
**Status**: Pronto para produção pendente passos 3.1, 3.2 e 3.4
