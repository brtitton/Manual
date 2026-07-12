# Procedimento: Solicitação de recuperação de senha

> Aplica-se a: usuários finais do sistema AUTO / GLPI.
> Público: equipe de suporte, técnicos de TI e usuários.
> Última atualização: 11/07/2026

---

## 1. Objetivo

Este procedimento descreve o passo a passo para que um usuário solicite a redefinição de senha quando esquecer o acesso ao sistema, e orienta a equipe de suporte sobre como acompanhar e corrigir eventuais falhas no envio.

---

## 2. Fluxo para o usuário

### 2.1 Acessar a tela de login

1. Abra o navegador e acesse a URL do sistema.
2. Na tela inicial de login, clique no link **"Esqueceu a senha?"**.

### 2.2 Informar o e-mail cadastrado

1. O modal **"Recuperar acesso"** será exibido.
2. Digite o **e-mail corporativo** cadastrado no sistema (o mesmo usado no login).
3. Clique no botão **"Enviar link de recuperação"**.

> ⚠️ Importante: o sistema sempre exibe a mensagem genérica de sucesso, mesmo que o e-mail não esteja cadastrado. Isso é uma medida de segurança para não revelar quais e-mails existem na base.

### 2.3 Aguardar o e-mail

1. Verifique a caixa de entrada do e-mail informado.
2. O e-mail de recuperação pode levar alguns minutos para chegar.
3. Caso não encontre na caixa de entrada, verifique as pastas **Spam**, **Lixeira** ou **Itens arquivados**.

### 2.4 Acessar o link de redefinição

1. Abra o e-mail com o assunto relacionado à recuperação de senha.
2. Clique no botão/link de redefinição.
3. O link é válido por **30 minutos**. Após esse prazo, será necessário solicitar um novo.

### 2.5 Definir nova senha

1. Na tela de redefinição, digite a **nova senha**.
2. Confirme a nova senha no segundo campo.
3. Clique em **"Redefinir senha"**.
4. Após a confirmação, faça login com a nova senha.

---

## 3. Requisitos de senha

A nova senha deve atender às regras configuradas no sistema. Normalmente:

- Mínimo de 8 caracteres.
- Pelo menos uma letra maiúscula.
- Pelo menos um número.
- Pelo menos um caractere especial (quando exigido pela política de segurança).

> As regras exatas podem ser consultadas no Painel Admin → Configurações do Sistema → Segurança e política de senha.

---

## 4. Fluxo para a equipe de suporte

### 4.1 Usuário relatou não receber o e-mail

1. Confirme com o usuário:
   - Qual e-mail foi informado no formulário.
   - Se o e-mail está correto e ativo.
   - Se verificou spam/lixeira.

2. Verifique se o e-mail do usuário está cadastrado e ativo no sistema:
   - Painel Admin → Usuários.
   - Filtre pelo e-mail ou nome.

3. Verifique os logs de envio:
   - Painel Admin → Configurações do Sistema → Configurações de Envio de E-mail (n8n, chamados…) → Log de envios.
   - Ou consulte o arquivo: `includes/logs/email_dispatch.log`.
   - Filtre por evento `recovery` para ver o envio ao usuário.

4. Verifique se a cópia de auditoria foi enviada:
   - Normalmente o sistema envia uma cópia para `tihelpdesk@cohab.mg.gov.br`.
   - Se a cópia chegou mas o e-mail do usuário não, pode haver bloqueio no servidor de e-mail para destinatários externos.

### 4.2 Reenvio manual

Se necessário, oriente o usuário a:

1. Repetir o passo 2.2 (solicitar nova recuperação).
2. Aguardar alguns minutos.
3. Verificar novamente caixa de entrada e spam.

> Não existe botão de reenvio manual no painel. Cada nova solicitação gera um novo token e invalida o anterior.

### 4.3 Falha persistente no envio

1. Teste o envio SMTP:
   - Painel Admin → Configurações do Sistema → E-mail (SMTP).
   - Clique em **"Enviar teste"** para um e-mail interno e um externo.

2. Verifique o `error_log` do PHP/Apache no horário da solicitação.

3. Verifique se as configurações SMTP estão corretas:
   - Host, porta, segurança, usuário e senha.

4. Se o problema for apenas para domínios externos (@gmail, @outlook etc.), verifique com a equipe de e-mail responsável se há bloqueio no servidor de saída.

---

## 5. Arquivos e telas envolvidos

| Etapa | Arquivo / Tela |
|---|---|
| Tela de login + modal | `Index.php` |
| JavaScript do modal | `includes/js/script.js` |
| Endpoint de recuperação | `includes/api/email/enviar_recuperacao.php` |
| Tela de redefinição | `redefinir_senha.php` |
| Envio SMTP | `includes/api/email/enviar_email_simples.php` |
| Log de envios | `includes/classes/EmailLog.php` → `includes/logs/email_dispatch.log` |
| Configurações SMTP | Painel Admin → Configurações do Sistema → E-mail (SMTP) |
| Política de senha | Painel Admin → Configurações do Sistema → Segurança e política de senha |

---

## 6. Observações de segurança

- O link de redefinição é válido por **30 minutos** e pode ser usado uma única vez.
- Tokens antigos são invalidados automaticamente quando um novo é gerado.
- Nunca envie senhas temporárias por e-mail, WhatsApp ou outro canal não seguro.
- Se houver suspeita de tentativa de acesso indevido, verifique os logs de auditoria.

---

## 7. Referências

- Análise técnica do fluxo: `docs/procedimentos/analise_fluxo_recuperacao_senha_20260618.md`
- Procedimentos técnicos: `docs/procedimentos/`
