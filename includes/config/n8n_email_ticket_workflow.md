# Procedimento n8n - criar chamado a partir de e-mail

Este procedimento descreve como monitorar a caixa `tihelpdesk` no n8n e criar um chamado automaticamente no GLPI quando chegar uma nova mensagem.

## 1. Premissas

- A integração n8n deve estar habilitada em `includes/config/n8n_config.php`.
- Use o mesmo token configurado em `api_token`.
- A tabela `email_ticket_imports` deve existir. A estrutura está em `database/migrations/20260607_email_ticket_imports.sql`.
- O endpoint não usa sessão de navegador. A autenticação é por token.

Endpoint:

```text
https://SEU_DOMINIO/glpi/includes/api/n8n/n8n_email_tickets.php
```

Headers:

```text
Authorization: Bearer TOKEN_CONFIGURADO
Content-Type: application/json
```

Também é aceito:

```text
X-N8N-Token: TOKEN_CONFIGURADO
```

## 2. Workflow recomendado

1. Crie um workflow no n8n.
2. Adicione um gatilho de e-mail, como **IMAP Email Trigger** ou o conector equivalente usado no ambiente.
3. Configure a caixa `tihelpdesk`.
4. Ative a leitura de corpo em texto e anexos.
5. Adicione um nó **Set** ou **Code** para normalizar os campos.
6. Adicione um nó **HTTP Request** para chamar o endpoint do GLPI.
7. Se o retorno indicar `duplicate = true`, finalize o fluxo sem erro.
8. Se o retorno indicar `success = true`, mova o e-mail para uma pasta processada ou aplique uma marca.
9. Se houver erro, registre em log do n8n e mantenha o e-mail para reprocessamento controlado.

## 3. Corpo JSON sem anexos

```json
{
  "message_id": "{{$json.messageId}}",
  "from_email": "{{$json.from.address}}",
  "from_name": "{{$json.from.name}}",
  "subject": "{{$json.subject}}",
  "body": "{{$json.text}}",
  "received_at": "{{$json.date}}",
  "ticket_type": "E-mail",
  "ticket_motive": "Solicitação recebida por e-mail",
  "urgencia": "media"
}
```

Campos aceitos:

- `message_id`: identificador único do e-mail. Evita abertura duplicada.
- `from_email`: e-mail do remetente.
- `from_name`: nome do remetente.
- `subject`: assunto do e-mail.
- `body`, `body_text` ou `text`: corpo da mensagem.
- `received_at`: data de recebimento.
- `ticket_type` ou `ticket_type_id`: tipo do chamado.
- `ticket_motive` ou `ticket_motive_id`: motivo do chamado.
- `urgencia` ou `priority`: `baixa`, `media` ou `alta`.

## 4. Corpo JSON com anexos em base64

Use este formato quando o nó de e-mail entregar anexos como dados binários convertidos para base64:

```json
{
  "message_id": "{{$json.messageId}}",
  "from_email": "{{$json.from.address}}",
  "from_name": "{{$json.from.name}}",
  "subject": "{{$json.subject}}",
  "body": "{{$json.text}}",
  "received_at": "{{$json.date}}",
  "attachments": [
    {
      "filename": "documento.pdf",
      "content_base64": "JVBERi0xLjQ..."
    }
  ]
}
```

## 5. Envio multipart com anexos

Quando o n8n usar **HTTP Request** com `Send Binary Data`, envie:

- Campos de formulário com os dados do chamado.
- Arquivos em `attachments[]`.
- Alternativamente, um campo `payload` com o JSON dos metadados e os arquivos em `attachments[]`.

O GLPI aceita até 10 MB por anexo para esta integração.

Formatos aceitos:

- PDF.
- JPG, JPEG, PNG, BMP, WEBP.
- TXT e CSV.
- DOC, DOCX, XLS e XLSX.

## 6. Controle de duplicidade

A tabela `email_ticket_imports` grava `message_id` com chave única.

Se o mesmo e-mail for processado novamente, o endpoint retorna:

```json
{
  "success": true,
  "duplicate": true,
  "message": "E-mail já importado.",
  "chamado_id": 123
}
```

Neste caso o n8n não deve abrir nova solicitação.

## 7. Retorno esperado

Sucesso:

```json
{
  "success": true,
  "duplicate": false,
  "message": "Chamado criado com sucesso.",
  "chamado_id": 123,
  "matched_user_id": 45,
  "attachments": [
    "uploads/chamados/email_20260607_103000_ab12cd3456_documento.pdf"
  ]
}
```

Erro de autenticação:

```json
{
  "success": false,
  "message": "Não autorizado."
}
```

Erro de validação:

```json
{
  "success": false,
  "message": "E-mail do remetente inválido."
}
```

## 8. Teste inicial

1. Envie um e-mail simples para a caixa monitorada.
2. Execute o workflow manualmente no n8n.
3. Confira se o retorno trouxe `success = true`.
4. Abra a tela de chamados e valide o chamado criado.
5. Execute o mesmo item novamente para confirmar que retorna `duplicate = true`.
6. Envie um e-mail com PDF e valide se o anexo aparece no chamado.

## 9. Observações de segurança

- Não grave o token do n8n em logs.
- Não exponha `includes/config/n8n_config.php` publicamente.
- Em produção, limite o acesso ao endpoint por firewall ou allowlist de IP do n8n quando possível.
- Mantenha o token fora de prints e documentação operacional compartilhada.
