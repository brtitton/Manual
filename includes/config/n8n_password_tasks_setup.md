# Procedimento n8n - alteração de senha por chamado

## 1. Objetivo

Este procedimento descreve como configurar o n8n para buscar senhas informadas pelo usuário no GLPI, executar a rotina externa de alteração de senha e devolver o resultado para o chamado.

O fluxo foi pensado para chamados em que o próprio solicitante pede alteração de senha.

Condição de disparo no GLPI:

- Tipo da solicitação: `Senha`
- Motivo: contém `Alterar Senha`
- Quem solicitou: `Para mim`

Quando essas condições são atendidas, o GLPI envia um link seguro para o usuário informar a senha. Depois que o usuário confirma, o n8n pode buscar a tarefa pela API.

## 2. Arquivos envolvidos no GLPI

- `openticket.php`
  - Detecta o tipo/motivo do chamado e dispara o envio do link.
- `senha_chamado.php`
  - Tela acessada pelo usuário para informar e confirmar a senha.
- `includes/classes/TicketPasswordReset.php`
  - Cria token, envia e-mail, criptografa/descriptografa senha e prepara tarefas para o n8n.
- `includes/api/n8n_password_tasks.php`
  - API consumida pelo n8n.
- `database/migrations/20260515_1300_create_ticket_password_resets.sql`
  - Estrutura da tabela `ticket_password_resets`.
- `includes/config/n8n_config.php`
  - Configuração local da integração.

## 3. Banco de dados

Execute a migration abaixo se a tabela ainda não existir:

```sql
database/migrations/20260515_1300_create_ticket_password_resets.sql
```

A tabela deve usar:

```sql
ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
```

Tabela principal:

```text
ticket_password_resets
```

Campos relevantes:

- `id`: identificador da tarefa para o n8n.
- `chamado_id`: chamado relacionado.
- `usuario_id`: usuário solicitante.
- `motivo`: motivo selecionado no chamado.
- `senha_criptografada`: senha reversível, usada somente até o processamento.
- `senha_md5`: hash MD5 da senha (campo legado, mantido para compatibilidade com workflows n8n existentes).
- `status`: controle do fluxo.
- `expira_em`: validade do link.
- `usado_em`: data em que o usuário informou a senha.
- `entregue_em`: data em que o n8n buscou a tarefa.
- `processado_em`: data em que o n8n concluiu ou informou erro.
- `erro_processamento`: mensagem de erro, se houver.

## 4. Configuração do GLPI

Arquivo:

```text
includes/config/n8n_config.php
```

Modelo:

```php
<?php
return [
    'enabled' => true,
    'api_token' => 'TROQUE_POR_UM_TOKEN_FORTE',
    'encryption_key' => 'TROQUE_POR_UMA_CHAVE_FORTE_E_FIXA',
    'password_link_ttl_minutes' => 30,
    'password_task_limit' => 20,
];
```

Regras importantes:

- `enabled` precisa estar como `true`.
- `api_token` é o segredo usado pelo n8n para autenticar.
- `encryption_key` deve ser fixa. Se mudar, senhas já gravadas não poderão ser descriptografadas.
- `password_link_ttl_minutes` define a validade do link enviado ao usuário.
- `password_task_limit` limita quantas tarefas são retornadas por consulta.

Em produção, use HTTPS e valores próprios do servidor.

## 5. Endpoints da API

Base:

```text
https://SEU_DOMINIO/glpi/includes/api/n8n_password_tasks.php
```

Autenticação obrigatória:

```http
Authorization: Bearer TOKEN_CONFIGURADO
```

Também é aceito:

```http
X-N8N-Token: TOKEN_CONFIGURADO
```

## 6. Buscar tarefas pendentes

Endpoint:

```text
GET https://SEU_DOMINIO/glpi/includes/api/n8n_password_tasks.php?action=list&limit=20
```

Resposta quando há tarefa:

```json
{
  "success": true,
  "count": 1,
  "data": [
    {
      "id": 1,
      "chamado_id": 415,
      "usuario_id": 22,
      "nome": "João Silva",
      "email": "joao@empresa.com",
      "usuario": "joao.silva",
      "cpf": "00000000000",
      "setor": "TI",
      "tipo_solicitacao": "Senha",
      "motivo": "Alterar Senha (Rede/Meu RH)",
      "assunto": "Alterar senha",
      "senha": "senha digitada pelo usuário",
      "senha_md5": "hash-md5-da-senha",
      "criado_em": "2026-05-15 10:00:00",
      "senha_informada_em": "2026-05-15 10:05:00"
    }
  ]
}
```

Importante:

- Ao chamar `action=list`, o GLPI muda as tarefas retornadas de `senha_informada` para `processando`.
- Se o n8n buscar e não concluir, a tarefa ficará em `processando`.
- O campo `senha` vem descriptografado apenas nessa resposta.
- O campo `senha_md5` continua disponível para scripts legados e contém MD5.

## 7. Confirmar sucesso

Endpoint:

```text
POST https://SEU_DOMINIO/glpi/includes/api/n8n_password_tasks.php?action=complete
```

Headers:

```http
Authorization: Bearer TOKEN_CONFIGURADO
Content-Type: application/json
```

Body:

```json
{
  "id": 1,
  "message": "Senha alterada com sucesso pelo n8n."
}
```

Resultado no GLPI:

- `status = concluido`
- `senha_criptografada = NULL`
- `erro_processamento = NULL`
- `processado_em = NOW()`
- O chamado recebe uma atualização automática com a mensagem enviada.

## 8. Registrar erro

Endpoint:

```text
POST https://SEU_DOMINIO/glpi/includes/api/n8n_password_tasks.php?action=fail
```

Headers:

```http
Authorization: Bearer TOKEN_CONFIGURADO
Content-Type: application/json
```

Body:

```json
{
  "id": 1,
  "error": "Falha ao alterar senha no serviço externo."
}
```

Resultado no GLPI:

- `status = erro`
- `erro_processamento` recebe a mensagem enviada.
- `processado_em = NOW()`
- O chamado recebe uma atualização automática informando a falha.

## 9. Passo a passo no n8n

### 9.1. Criar workflow

1. Acesse o n8n.
2. Crie um novo workflow.
3. Nome sugerido:

```text
GLPI - Processar alteração de senha
```

### 9.2. Node Cron

Tipo:

```text
Schedule Trigger
```

Sugestão:

- A cada 1 minuto em homologação.
- A cada 3 ou 5 minutos em produção.

### 9.3. Node HTTP Request - Buscar tarefas

Tipo:

```text
HTTP Request
```

Configuração:

- Method: `GET`
- URL:

```text
https://SEU_DOMINIO/glpi/includes/api/n8n_password_tasks.php?action=list&limit=20
```

- Authentication: `None`
- Send Headers: `true`

Header:

```text
Authorization: Bearer TOKEN_CONFIGURADO
```

O retorno esperado é um JSON com `success`, `count` e `data`.

### 9.4. Node IF - Existem tarefas?

Tipo:

```text
IF
```

Condição:

```text
{{ $json.count > 0 }}
```

Se `false`, o workflow termina.

Se `true`, segue para quebrar a lista de tarefas.

### 9.5. Node Code - Transformar lista em itens

Tipo:

```text
Code
```

Código:

```javascript
return ($json.data || []).map((item) => ({ json: item }));
```

Isso transforma cada tarefa em um item individual do n8n.

### 9.6. Node Switch - Separar por motivo

Tipo:

```text
Switch
```

Campo para avaliar:

```text
{{ $json.motivo }}
```

Sugestão de regras:

Regra 1:

```text
Contains: Rede/Meu RH
```

Regra 2:

```text
Contains: E-mail/VPN
```

Default:

```text
Motivo desconhecido
```

### 9.7. Node de execução da rotina

Use o tipo mais adequado ao ambiente:

- `SSH`
- `Execute Command`
- chamada HTTP para outro serviço;
- integração própria com AD, VPN, e-mail ou outro sistema.

Campos úteis disponíveis no item:

```text
{{ $json.id }}
{{ $json.chamado_id }}
{{ $json.nome }}
{{ $json.email }}
{{ $json.usuario }}
{{ $json.cpf }}
{{ $json.setor }}
{{ $json.tipo_solicitacao }}
{{ $json.motivo }}
{{ $json.assunto }}
{{ $json.senha }}
{{ $json.senha_md5 }}
```

Exemplo conceitual para script:

```text
usuario={{ $json.usuario }}
senha={{ $json.senha }}
motivo={{ $json.motivo }}
chamado={{ $json.chamado_id }}
```

Não grave a senha em logs.

### 9.8. Node HTTP Request - Complete

Use este node quando o script concluir com sucesso.

Method:

```text
POST
```

URL:

```text
https://SEU_DOMINIO/glpi/includes/api/n8n_password_tasks.php?action=complete
```

Headers:

```text
Authorization: Bearer TOKEN_CONFIGURADO
Content-Type: application/json
```

Body JSON:

```json
{
  "id": "{{ $json.id }}",
  "message": "Senha alterada com sucesso pelo n8n."
}
```

### 9.9. Node HTTP Request - Fail

Use este node quando o script falhar.

Method:

```text
POST
```

URL:

```text
https://SEU_DOMINIO/glpi/includes/api/n8n_password_tasks.php?action=fail
```

Headers:

```text
Authorization: Bearer TOKEN_CONFIGURADO
Content-Type: application/json
```

Body JSON:

```json
{
  "id": "{{ $json.id }}",
  "error": "Falha ao alterar senha. Verifique os logs do n8n."
}
```

## 10. Estrutura sugerida do workflow

```text
Schedule Trigger
  -> HTTP Request: Buscar tarefas
  -> IF: count > 0
  -> Code: data[] para itens
  -> Switch: motivo
      -> Rotina Rede/Meu RH
          -> Complete ou Fail
      -> Rotina E-mail/VPN
          -> Complete ou Fail
      -> Default
          -> Fail com motivo desconhecido
```

## 11. Teste controlado

1. Verifique se `includes/config/n8n_config.php` está com `enabled = true`.
2. Abra um chamado de teste:
   - Tipo: `Senha`
   - Motivo: `Alterar Senha (Rede/Meu RH)` ou `Alterar Senha(E-mail/VPN)`
   - Quem solicitou: `Para mim`
3. Confirme se o e-mail chegou ao usuário.
4. Acesse o link recebido.
5. Informe uma senha dentro da política definida.
6. No banco, confira se existe registro em:

```sql
SELECT id, chamado_id, usuario_id, motivo, senha_md5, status, expira_em, usado_em
FROM ticket_password_resets
ORDER BY id DESC
LIMIT 5;
```

7. O status deve estar como:

```text
senha_informada
```

8. Execute o workflow do n8n manualmente.
9. Após buscar tarefas, o status muda para:

```text
processando
```

10. Após o node `complete`, o status muda para:

```text
concluido
```

11. Verifique o histórico do chamado. Deve existir atualização automática.

## 12. Cuidados de segurança

- Não grave o campo `senha` em logs do n8n.
- Não envie a senha por e-mail.
- Não exponha o token em prints, logs ou documentação pública.
- Use HTTPS em produção.
- Restrinja o endpoint por firewall, proxy ou allowlist de IP, se possível.
- Troque `api_token` antes de publicar em produção.
- Mantenha `encryption_key` fora do Git.
- Não altere `encryption_key` após existirem tarefas pendentes.
- Após `complete`, o GLPI apaga `senha_criptografada`.

## 13. Problemas comuns

### API retorna 401

Verifique:

- Token no `n8n_config.php`.
- Header `Authorization: Bearer ...`.
- Espaços extras no token.

### API retorna integração desativada

Verifique:

```php
'enabled' => true
```

### Tarefa não aparece no n8n

Verifique:

- O chamado atende às condições de disparo?
- O usuário acessou o link e confirmou a senha?
- A tarefa está com `status = senha_informada`?
- O link expirou?

### Tarefa ficou em processando

Isso acontece quando o n8n buscou a tarefa, mas não chamou `complete` nem `fail`.

Verifique o workflow e trate todos os ramos de erro.

### Senha não descriptografa

Possíveis causas:

- `encryption_key` foi alterada.
- Extensão OpenSSL indisponível.
- Payload de senha foi corrompido.

## 14. Observação sobre hash da senha

O GLPI grava também `senha_md5` (campo legado) porque é consumido por workflows n8n existentes.
Esse campo ainda armazena **MD5**. A recomendação é atualizar o workflow n8n para não depender deste campo e, então, removê-lo do banco.

Sempre que possível, prefira usar a senha recebida no campo `senha` para executar a alteração no sistema de destino e evite armazenar hashes fora do banco.
