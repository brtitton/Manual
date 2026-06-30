# Gerenciador de Webhooks de Entrada — Implementação

**Data:** 20/06/2026
**Sprint:** Webhook Manager v1.0

---

## Contexto

O projeto já possuía webhooks de saída (N8N) e um receiver de automação, mas sem infraestrutura para gerenciar múltiplos webhooks de entrada de sistemas externos. O webhook SGH/Boleto 2ª via (arquivo `WEBHOOK_SGH_JSON_SQL_19.06_222630.zip`) foi o gatilho para criar uma solução genérica e extensível.

---

## Arquitetura implementada

```
Sistema externo → POST /includes/api/webhook/receive.php?slug=<slug>
                        ↓
                  WebhookRouter (receive.php)
                  ├── Valida método POST
                  ├── Busca endpoint por slug na tabela webhook_endpoints
                  ├── Valida token: hash_equals(SHA-256(token), token_hash)
                  ├── Valida IP whitelist (CIDR)
                  ├── Resolve handler: includes/classes/webhook_handlers/{HandlerClass}.php
                  ├── Executa handler->handle($conn, $payload, $config)
                  ├── Loga em webhook_logs (sem PII)
                  └── Atualiza stats em webhook_endpoints
```

---

## Arquivos criados

| Arquivo | Tipo | Propósito |
|---|---|---|
| `database/migrations/20260620_0000_create_webhook_manager.sql` | SQL | 3 tabelas |
| `includes/classes/WebhookHandlerInterface.php` | PHP | Interface para handlers |
| `includes/classes/WebhookManager.php` | PHP | CRUD endpoints, token, logs, stats |
| `includes/classes/webhook_handlers/SghBoletoHandler.php` | PHP | Handler SGH boleto 2ª via |
| `includes/api/webhook/receive.php` | PHP | Router público de recebimento |
| `includes/api/admin/admin_webhook_manager.php` | PHP | API admin CRUD |
| `includes/api/admin/admin_webhook_logs.php` | PHP | API admin logs |
| `includes/partials/admin_webhook_manager_panel.php` | PHP | Painel admin |
| `includes/js/admin_webhook_manager.js` | JS | Frontend do painel |

### Arquivos modificados

| Arquivo | Alteração |
|---|---|
| `admin.php` | Novo card "Webhooks de Entrada" + content-section com partial |
| `includes/config/module_registry.json` | Entrada `webhook_manager` adicionada |

---

## Tabelas criadas

### `webhook_endpoints`
Cadastro de endpoints. Campos principais: `slug` (único, usado na URL), `token_hash` (SHA-256 do token — nunca o token em plain), `token_hint` (primeiros 8 chars para exibição), `handler_class`, `allowed_ips` (CIDR), stats `total_received`/`total_errors`.

### `webhook_logs`
Log de recebimentos. **Sem payload_raw** (PII — CPF, telefone ficam na tabela do handler). Campos: `status` (processed/duplicate/error/unauthorized), `processing_ms`, `payload_hash`, `error_msg`.

### `sgh_boleto_webhook_recebidos`
Dados do handler SGH. Dedup por `payload_hash` (SHA-256). Campos: `rec1`, `rec2`, `contrato`, `nome`, `cpf`, `cpf_digits`, `telefone`, `telefone_digits`, `data_contato`, `hora_contato`, `origem_ip`.

---

## Segurança

| Mecanismo | Implementação |
|---|---|
| Autenticação | `hash_equals(token_hash, hash('sha256', $receivedToken))` — timing-safe |
| Token exposto 1x | Retornado plain só na criação ou rotate; depois apenas hint (8 chars + `...`) |
| IP whitelist | CIDR via `ipInCidr()` em WebhookManager; null = aceita todos |
| PII em logs | Payload não gravado em `webhook_logs`; handler grava em tabela própria |
| CSRF admin | `security_require_csrf_json()` em todo POST admin |
| Auth admin | `security_require_admin_or_developer_json()` |

---

## Como adicionar um novo handler

1. Criar `includes/classes/webhook_handlers/MeuHandler.php` implementando `WebhookHandlerInterface`
2. Adicionar `'MeuHandler' => 'Meu Sistema — Descrição'` em `WebhookManager::HANDLERS`
3. O handler aparece automaticamente no select do modal de cadastro

### Assinatura obrigatória
```php
class MeuHandler implements WebhookHandlerInterface {
    public static function label(): string { return 'Meu Sistema'; }
    public function handle(PDO $conn, array $payload, array $config): array {
        // retorna: ['success'=>bool, 'status'=>'processed'|'duplicate'|'error', 'message'=>string, 'data'=>array]
    }
}
```

---

## URL de recebimento

```
POST /includes/api/webhook/receive.php?slug=<slug>
Header: X-Webhook-Token: <token>
Content-Type: application/json
```

---

## SGH Boleto — Campos esperados

```json
{
  "rec1": "REC.1",
  "rec2": "REC2",
  "contrato": "123456789",
  "nome": "Nome do Mutuário",
  "cpf": "123.456.789-09",
  "telefone": "(31) 99999-9999",
  "data": "20/06/2026",
  "hora": "14:30"
}
```

Aceita também array posicional na mesma ordem. Suporta datas em `YYYY-MM-DD`, `DD/MM/YYYY` ou `DD-MM-YYYY`.

---

## Teste cURL (Linux/produção)

```bash
curl -X POST "https://ti.cohab.mg.gov.br/glpi/includes/api/webhook/receive.php?slug=sgh-boleto" \
  -H "Content-Type: application/json" \
  -H "X-Webhook-Token: SEU_TOKEN" \
  -d '{"rec1":"REC.1","rec2":"REC2","contrato":"123456789","nome":"João Silva","cpf":"123.456.789-09","telefone":"(31) 99999-9999","data":"20/06/2026","hora":"14:30"}'
```

**Respostas:**
- `201 {"success":true,"status":"processed"}` — gravado
- `200 {"success":true,"status":"duplicate"}` — duplicado ignorado
- `401 {"success":false,"message":"Token inválido."}` — token errado
- `422 {"success":false,"status":"error","message":"..."}` — payload inválido

---

## Futuras integrações previstas

- SGH Financeiro
- Sistema de RH (admissão/demissão)
- Prefeitura / sistemas municipais
- Qualquer sistema externo que envie POST JSON com token
