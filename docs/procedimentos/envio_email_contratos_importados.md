# Procedimento: Envio de e-mail para Contratos Importados

> Aplica-se a: equipe operacional que realiza o envio de boletos/comunicações por e-mail.
> Público: administradores e operadores do sistema AUTO / GLPI.
> Última atualização: 11/07/2026

---

## 1. Objetivo

Este procedimento descreve o fluxo completo de envio de e-mail em lote para os titulares cadastrados em **Contratos Importados**, incluindo a etapa de confirmação de e-mail (double opt-in) e o envio efetivo do boleto/comunicação.

---

## 2. Pré-requisitos

- Estar logado no sistema com perfil de administrador.
- Os contratos já devem estar importados na grid de **Contratos Importados**.
- Os contratos devem possuir **e-mail** cadastrado.
- Os boletos/PDFs devem estar vinculados aos contratos (quando o envio incluir anexo).
- Deve existir ao menos um **template de e-mail** cadastrado.

---

## 3. Fluxo de envio

O envio funciona em **duas etapas** quando o e-mail do titular ainda não foi confirmado.

### 3.1 Acessar o painel

1. Acesse **Administração → Automação → Envio em Lote**.
2. Expanda o accordion **Contratos Importados**.
3. Aguarde a grid carregar os registros.

### 3.2 Selecionar os contratos

1. Marque os contratos desejados na coluna de checkbox.
   - Para marcar todos os registros visíveis, use o checkbox do cabeçalho.
   - Para marcar todos os registros do filtro atual (incluindo outras páginas), use a opção de seleção avançada.
2. (Opcional) Filtre por status, protocolo, canal ou retenção antes de selecionar.

### 3.3 Abrir o modal de envio

1. Clique no botão **"Enviar selecionados"**.
2. No modal exibido:
   - Selecione o **template de e-mail** desejado.
   - Configure o **tamanho do lote** (padrão: 30) e a **pausa entre lotes** (padrão: 30 segundos).
3. Clique em **"Confirmar envio"**.

---

## 4. Primeira etapa: e-mail de confirmação

Se o endereço de e-mail do titular **nunca foi confirmado**, o sistema envia primeiro um e-mail de validação com o assunto:

> **Confirme seu e-mail — COHAB**

O titular deve clicar no botão **"Confirmar meu e-mail"** contido na mensagem.

### O que acontece nesta etapa

- O sistema **não envia o boleto** ainda.
- O status do contrato na grid fica como **"Pendente"**.
- A observação do contrato registra: *"E-mail de validação enviado — aguardando confirmação do titular."*
- O toast de retorno mostra algo como:
  > Enviados: 0 | Aguardando validação: 15 | Retidos: 0 | Erros: 0

---

## 5. Como verificar se o titular confirmou o e-mail

### 5.1 Pela grid de Contratos Importados

1. Recarregue a grid.
2. Verifique a coluna **"E-mail confirmado"** do contrato.
   - **Sim** → o e-mail já foi validado.
   - **Não** → ainda não confirmou.
3. Também é possível verificar a coluna **Status** e **Observação**.
4. Depois de confirmado, o contrato volta ao status **"Pendente"** normal, pronto para receber o e-mail principal.

### 5.2 Pelo banco de dados

Execute no phpMyAdmin:

```sql
SELECT * FROM email_confirmados WHERE email = 'email@exemplo.com';
```

Se houver registro, o e-mail já foi confirmado.

### 5.3 Pelo log de e-mails

Consulte o arquivo:

```
includes/logs/email_dispatch.log
```

Ou execute no banco:

```sql
SELECT * FROM email_log
WHERE destinatario = 'email@exemplo.com'
ORDER BY created_at DESC;
```

Procure por eventos `contrato_validacao` com status `ok`.

### 5.4 Página de confirmação do titular

Quando o titular clica no link, ele acessa:

```
includes/api/contratos/confirmar_email.php?token=...
```

E visualiza a mensagem:

> **E-mail confirmado**  
> Obrigado! Seu e-mail foi validado com sucesso. Você receberá as próximas comunicações normalmente.

---

## 6. Segunda etapa: envio do e-mail principal (com boleto)

**O e-mail principal NÃO é enviado automaticamente após a confirmação.**

Você deve repetir o processo de envio:

1. Selecione novamente os contratos que estavam aguardando confirmação.
2. Clique em **"Enviar selecionados"**.
3. Escolha o mesmo template (ou outro template adequado).
4. Confirme o envio.

### O que acontece nesta etapa

- Como o e-mail já está confirmado na tabela `email_confirmados`, o sistema envia o **e-mail principal** com o conteúdo do template.
- Se o template estiver configurado para anexar o PDF do contrato, o boleto será anexado.
- O link do PDF/boleto será incluído no corpo do e-mail.
- O status do contrato muda para **"Enviado"**.
- A coluna **Envio** exibe a data/hora do envio.
- Se houver PDF vinculado com validade, o contrato fica **retido por e-mail** até a data de expiração do link, evitando reenvios duplicados.

---

## 7. Status possíveis

| Status | Significado |
|---|---|
| **Pendente** | Ainda não foi enviado nenhum e-mail, ou o e-mail de validação foi enviado e está aguardando confirmação. |
| **Aguardando validação** | Estado interno. Na grid aparece como "Pendente", mas a observação indica aguardando confirmação. |
| **Enviado** | O e-mail principal foi enviado com sucesso. |
| **Erro** | Houve falha no envio (e-mail inválido, servidor indisponível, etc.). |
| **Retido** | O contrato foi enviado recentemente e o link do boleto ainda é válido — não pode ser reenviado até a validade expirar. |

---

## 8. Boas práticas

- Sempre verifique se o titular confirmou o e-mail antes de tentar o segundo envio.
- Envie em lotes pequenos (máximo 30 a 50) para não sobrecarregar o servidor de e-mail.
- Mantenha uma pausa de pelo menos 30 segundos entre lotes.
- Monitore o log `includes/logs/email_dispatch.log` em caso de erros.
- Não reenvie para contratos com status "Enviado" enquanto estiverem retidos.

---

## 9. Telas e arquivos envolvidos

| Etapa | Arquivo / Tela |
|---|---|
| Grid de contratos | `includes/partials/admin_contratos_envio_panel.php` |
| JavaScript da grid | `includes/js/admin_contratos_envio.js` |
| API de envio em lote | `includes/api/contratos/enviar_email_contrato.php` |
| Validação de e-mail | `includes/classes/EmailValidator.php` |
| Confirmação de e-mail | `includes/classes/EmailConfirmados.php` |
| Endpoint público de confirmação | `includes/api/contratos/confirmar_email.php` |
| Log de envios | `includes/logs/email_dispatch.log` / tabela `email_log` |
| Tabela de e-mails confirmados | `email_confirmados` |
| Tabela de contratos | `whatsapp_contratos` |

---

## 10. Problemas comuns

| Problema | Causa provável | Solução |
|---|---|---|
| Envio mostra "Aguardando validação: X" | O e-mail do titular nunca foi confirmado. | Aguardar o titular clicar no link de confirmação. |
| Grid mostra "Nenhum registro" | Accordion fechou ou a grid não carregou. | Expandir o accordion Contratos Importados novamente. |
| Contrato aparece "Retido" | Já foi enviado e o link ainda é válido. | Aguardar a data de validade expirar. |
| Erro no envio | E-mail inválido, caixa cheia, servidor indisponível. | Verificar o e-mail e tentar novamente. |
| Boleto não anexou | Contrato não possui PDF vinculado. | Vincular o PDF ao contrato antes de enviar. |

---

## 11. Referências

- Procedimento de importação de contratos: `docs/procedimentos/` (adicione o link quando existir)
- Análise técnica do fluxo: `docs/procedimentos/analise_fluxo_recuperacao_senha_20260618.md`
